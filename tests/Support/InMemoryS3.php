<?php

declare(strict_types=1);

namespace Tests\Support;

use Aws\Api\DateTimeResult;
use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\RequestInterface;

/**
 * A bucket that lives in memory, standing in for S3 behind the real AWS client and the real Flysystem adapter.
 *
 * Nothing leaves the process, so a test with it proves how the application drives an S3 disk (which calls, which keys,
 * which visibility) and never that a real bucket, credentials or network work. Only what the application uses is answered.
 */
final class InMemoryS3
{
    /** @var array<string, array{body: string, type: string, acl: string|null}> */
    public array $objects = [];

    /** @var list<array{command: string, bucket: string, key: string|null}> */
    public array $calls = [];

    /** The value to hand to a disk's `handler` setting. */
    public function handler(): callable
    {
        return fn (CommandInterface $command, RequestInterface $request): PromiseInterface => $this->answer($command);
    }

    /** @return list<string> The keys of every call of this kind, in order. */
    public function keysOf(string $command): array
    {
        return array_values(array_map(fn (array $call) => (string) $call['key'], array_filter($this->calls, fn (array $call) => $call['command'] === $command)));
    }

    private function answer(CommandInterface $command): PromiseInterface
    {
        $name = $command->getName();
        $key = $command['Key'] ?? null;
        $this->calls[] = ['command' => $name, 'bucket' => (string) ($command['Bucket'] ?? ''), 'key' => $key];

        return match ($name) {
            'PutObject' => $this->put($command),
            'HeadObject' => isset($this->objects[$key]) ? $this->result($this->head($key)) : $this->missing($command),
            'GetObject' => isset($this->objects[$key]) ? $this->result($this->head($key) + ['Body' => Utils::streamFor($this->objects[$key]['body'])]) : $this->missing($command),
            'DeleteObject' => $this->delete($key),
            'ListObjectsV2' => $this->list($command),
            default => $this->result([]),
        };
    }

    private function put(CommandInterface $command): PromiseInterface
    {
        $body = $command['Body'];

        $this->objects[$command['Key']] = [
            'body' => is_string($body) ? $body : (string) Utils::streamFor($body),
            'type' => (string) ($command['ContentType'] ?? 'application/octet-stream'),
            'acl' => $command['ACL'] ?? null,
        ];

        return $this->result(['ETag' => '"'.md5($this->objects[$command['Key']]['body']).'"']);
    }

    private function delete(?string $key): PromiseInterface
    {
        unset($this->objects[$key]);

        return $this->result([]);
    }

    /**
     * What a listing under a prefix returns. Like the real service it leaves `Contents` and `CommonPrefixes` out altogether when
     * there is nothing, because the adapter asks "does this folder exist?" by whether those keys are present.
     */
    private function list(CommandInterface $command): PromiseInterface
    {
        $prefix = (string) ($command['Prefix'] ?? '');
        $delimiter = (string) ($command['Delimiter'] ?? '');
        $contents = [];
        $prefixes = [];

        foreach (array_keys($this->objects) as $key) {
            if (! str_starts_with($key, $prefix)) {
                continue;
            }

            $rest = substr($key, strlen($prefix));

            if ($delimiter !== '' && str_contains($rest, $delimiter)) {
                $prefixes[$prefix.strstr($rest, $delimiter, true).$delimiter] = ['Prefix' => $prefix.strstr($rest, $delimiter, true).$delimiter];

                continue;
            }

            $contents[] = ['Key' => $key, 'Size' => strlen($this->objects[$key]['body']), 'LastModified' => new DateTimeResult('now')];
        }

        return $this->result(array_filter([
            'Contents' => $contents ?: null,
            'CommonPrefixes' => array_values($prefixes) ?: null,
            'IsTruncated' => false,
        ], fn ($value) => $value !== null));
    }

    /** @return array<string, mixed> */
    private function head(string $key): array
    {
        return [
            'ContentLength' => strlen($this->objects[$key]['body']),
            'ContentType' => $this->objects[$key]['type'],
            'LastModified' => new DateTimeResult('now'),
            'ETag' => '"'.md5($this->objects[$key]['body']).'"',
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function result(array $data): PromiseInterface
    {
        return Create::promiseFor(new Result($data));
    }

    private function missing(CommandInterface $command): PromiseInterface
    {
        return Create::rejectionFor(new S3Exception('Not Found', $command, [
            'code' => 'NotFound',
            'response' => new Response(404),
        ]));
    }
}
