<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeDocument;
use App\Models\User;
use App\UserType;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InMemoryS3;

/*
 * Documents on S3, as far as it can be shown without a bucket.
 *
 * The AWS client and the Flysystem adapter are the real ones; the bucket is an in-memory stand-in (Tests\Support\InMemoryS3), and
 * the credentials below are made up and go nowhere. So these tests prove how the application drives an S3 disk — the calls it
 * makes, the keys it writes, that nothing is left on the server's own disk, that the local default is untouched. They do NOT prove
 * that a real bucket, real credentials or the network work; that needs the real environment and `security:production-check`.
 */

/** The filesystems config file, read again with these environment values set (and the real ones put back afterwards). */
function filesystemsConfigWith(array $env): array
{
    $before = [];

    foreach ($env as $name => $value) {
        $before[$name] = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    try {
        return require config_path('filesystems.php');
    } finally {
        foreach ($before as $name => [$process, $envValue, $serverValue]) {
            $process === false ? putenv($name) : putenv("{$name}={$process}");
            $envValue === null ? Arr::forget($_ENV, $name) : $_ENV[$name] = $envValue;
            $serverValue === null ? Arr::forget($_SERVER, $name) : $_SERVER[$name] = $serverValue;
        }
    }
}

/** Make the named disk an S3 disk backed by the in-memory bucket, keeping every other setting the application gave it. */
function s3BackedDisk(string $disk, InMemoryS3 $bucket, array $overrides = []): void
{
    config(["filesystems.disks.{$disk}" => array_merge(config("filesystems.disks.{$disk}"), [
        'driver' => 's3',
        'bucket' => 'oralcares-test-bucket',
        'region' => 'ap-south-1',
        'key' => 'AKIAFAKEFAKEFAKEFAKE',
        'secret' => 'not-a-real-secret',
        'root' => '',
        'handler' => $bucket->handler(),
    ], $overrides)]);

    Storage::forgetDisk($disk);
}

it('keeps the local disks as the default and builds no S3 client unless asked', function () {
    $config = filesystemsConfigWith([]);

    expect($config['default'])->toBe('local')
        ->and($config['disks']['private']['driver'])->toBe('local')
        ->and($config['disks']['private']['root'])->toEndWith('private-documents')
        ->and($config['disks']['backups']['driver'])->toBe('local')
        ->and($config['disks']['backups']['root'])->toEndWith('backups')
        ->and(Storage::disk('private'))->not->toBeInstanceOf(AwsS3V3Adapter::class);
});

it('turns the root of an S3 disk into a key prefix in the bucket, never a path on the server', function () {
    $local = filesystemsConfigWith([]);
    $plain = filesystemsConfigWith(['PRIVATE_FILESYSTEM_DRIVER' => 's3', 'BACKUP_FILESYSTEM_DRIVER' => 's3']);
    $prefixed = filesystemsConfigWith([
        'PRIVATE_FILESYSTEM_DRIVER' => 's3', 'PRIVATE_AWS_PATH_PREFIX' => 'documents',
        'BACKUP_FILESYSTEM_DRIVER' => 's3', 'BACKUP_AWS_PATH_PREFIX' => 'db',
    ]);

    /* A server path under storage/ carries the release folder, so every release would have looked for its documents in a different place. */
    expect($local['disks']['private']['root'])->toContain('storage')
        ->and($plain['disks']['private']['root'])->toBe('')
        ->and($plain['disks']['backups']['root'])->toBe('')
        ->and($prefixed['disks']['private']['root'])->toBe('documents')
        ->and($prefixed['disks']['backups']['root'])->toBe('db');
});

it('reads credentials and endpoints from the environment and carries none of its own', function () {
    $empty = filesystemsConfigWith([])['disks'];
    $set = filesystemsConfigWith([
        'PRIVATE_AWS_ACCESS_KEY_ID' => 'id-from-env', 'PRIVATE_AWS_SECRET_ACCESS_KEY' => 'secret-from-env',
        'PRIVATE_AWS_DEFAULT_REGION' => 'ap-south-1', 'PRIVATE_AWS_BUCKET' => 'docs-bucket',
        'PRIVATE_AWS_ENDPOINT' => 'https://s3.example.test', 'PRIVATE_AWS_USE_PATH_STYLE_ENDPOINT' => 'true',
    ])['disks']['private'];

    expect($empty['private']['key'])->toBeEmpty()
        ->and($empty['private']['secret'])->toBeEmpty()
        ->and($empty['private']['bucket'])->toBeEmpty()
        ->and($set)->toMatchArray([
            'key' => 'id-from-env', 'secret' => 'secret-from-env', 'region' => 'ap-south-1', 'bucket' => 'docs-bucket',
            'endpoint' => 'https://s3.example.test', 'use_path_style_endpoint' => true, 'visibility' => 'private', 'throw' => true,
        ]);
});

it('has no access key or secret written into the config or either env template', function () {
    $files = [config_path('filesystems.php'), base_path('.env.example'), base_path('docs/deployment/env.production.example')];

    foreach ($files as $file) {
        $text = File::get($file);

        expect(preg_match('/AKIA[0-9A-Z]{16}/', $text))->toBe(0, "{$file} holds what looks like an AWS access key id");
        expect(preg_match('/(?:SECRET|KEY)[A-Z_]*=[A-Za-z0-9\/+=]{30,}/', $text))->toBe(0, "{$file} holds what looks like a secret");
    }
});

it('writes, reads, downloads, checks and deletes a document through the S3 driver', function () {
    $bucket = new InMemoryS3;
    s3BackedDisk('private', $bucket);
    $disk = Storage::disk('private');

    expect($disk)->toBeInstanceOf(AwsS3V3Adapter::class);

    $disk->put('patients/12/xray.pdf', '%PDF-1.4 fake bytes');

    expect($disk->exists('patients/12/xray.pdf'))->toBeTrue()
        ->and($disk->get('patients/12/xray.pdf'))->toBe('%PDF-1.4 fake bytes')
        ->and($disk->exists('patients/12/missing.pdf'))->toBeFalse();

    $response = $disk->download('patients/12/xray.pdf', 'Xray 12.pdf');
    ob_start();
    $response->sendContent();
    $sent = ob_get_clean();

    expect($sent)->toBe('%PDF-1.4 fake bytes')
        ->and($response->headers->get('Content-Disposition'))->toContain('Xray 12.pdf');

    $disk->delete('patients/12/xray.pdf');

    expect($disk->exists('patients/12/xray.pdf'))->toBeFalse()
        ->and($bucket->keysOf('PutObject'))->toBe(['patients/12/xray.pdf'])
        ->and($bucket->keysOf('DeleteObject'))->toBe(['patients/12/xray.pdf'])
        ->and(collect($bucket->calls)->pluck('bucket')->unique()->all())->toBe(['oralcares-test-bucket']);
});

it('writes every object private, so nothing can be reached by a public link', function () {
    $bucket = new InMemoryS3;
    s3BackedDisk('private', $bucket);

    Storage::disk('private')->put('company/offer.pdf', 'x');

    expect($bucket->objects['company/offer.pdf']['acl'])->toBe('private');
});

it('puts a key prefix in front of every key when one is configured', function () {
    $bucket = new InMemoryS3;
    s3BackedDisk('private', $bucket, ['root' => 'documents']);

    Storage::disk('private')->put('company/offer.pdf', 'x');
    Storage::disk('private')->exists('company/offer.pdf');

    expect(array_keys($bucket->objects))->toBe(['documents/company/offer.pdf'])
        ->and($bucket->keysOf('HeadObject'))->toBe(['documents/company/offer.pdf']);
});

it('signs a temporary link locally, with an expiry, without calling out', function () {
    $bucket = new InMemoryS3;
    s3BackedDisk('private', $bucket);

    $url = Storage::disk('private')->temporaryUrl('company/offer.pdf', now()->addMinutes(5));

    expect($url)->toContain('oralcares-test-bucket')
        ->and($url)->toContain('X-Amz-Signature=')
        ->and($url)->toContain('X-Amz-Expires=')
        ->and($bucket->calls)->toBeEmpty();
});

it('lets a person upload, download and delete an employee document on an S3 private disk, and leaves nothing on the server', function () {
    $bucket = new InMemoryS3;
    s3BackedDisk('private', $bucket);
    Storage::fake('quarantine');
    $localFolder = storage_path('app/private-documents');
    $localBefore = File::isDirectory($localFolder) ? count(File::allFiles($localFolder)) : 0;

    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $employee = CompanyEmployee::factory()->create();

    $this->actingAs($admin)->post(route('company.people.employees.documents.store', $employee), [
        'title' => 'Offer letter', 'category' => 'offer_letter', 'file' => UploadedFile::fake()->create('offer.pdf', 50, 'application/pdf'),
    ])->assertSessionHasNoErrors();

    $document = CompanyEmployeeDocument::query()->where('employee_id', $employee->id)->firstOrFail();

    expect($bucket->objects)->toHaveCount(1)
        ->and(array_keys($bucket->objects))->toBe([$document->file_path])
        ->and($document->file_path)->toStartWith("company/employee-documents/{$employee->id}/")
        ->and($bucket->objects[$document->file_path]['acl'])->toBe('private');

    $download = $this->actingAs($admin)->get(route('company.people.documents.download', $document));
    $download->assertOk();
    expect($download->headers->get('Content-Disposition'))->toContain('offer.pdf');

    $this->actingAs($admin)->delete(route('company.people.documents.destroy', $document))->assertSessionHasNoErrors();

    expect($bucket->objects)->toBeEmpty()
        ->and(CompanyEmployeeDocument::query()->whereKey($document->id)->exists())->toBeFalse()
        ->and(File::isDirectory($localFolder) ? count(File::allFiles($localFolder)) : 0)->toBe($localBefore);
});

it('answers 404 for a document that is no longer in the bucket', function () {
    $bucket = new InMemoryS3;
    s3BackedDisk('private', $bucket);
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $document = CompanyEmployeeDocument::create([
        'employee_id' => CompanyEmployee::factory()->create()->id, 'title' => 'Gone', 'category' => 'offer_letter',
        'file_path' => 'company/employee-documents/1/gone.pdf', 'file_name' => 'gone.pdf', 'file_size' => 10, 'uploaded_by' => $admin->id,
    ]);

    $this->actingAs($admin)->get(route('company.people.documents.download', $document))->assertNotFound();
});

it('reports the private document disk as openable once the adapter is installed, and as broken when the region is missing', function () {
    $bucket = new InMemoryS3;

    s3BackedDisk('private', $bucket);
    Artisan::call('security:production-check');
    $ok = Artisan::output();

    s3BackedDisk('private', $bucket, ['region' => null]);
    Artisan::call('security:production-check');
    $broken = Artisan::output();

    /* This row only says the disk can be built from its settings; whether the bucket answers is for the real environment. */
    expect($ok)->toMatch('/\|\s*PASS\s*\|[^\n]*Private document storage opens/')
        ->and($broken)->toMatch('/\|\s*FAIL\s*\|[^\n]*Private document storage opens/');
});
