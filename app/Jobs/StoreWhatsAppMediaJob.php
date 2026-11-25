<?php

namespace App\Jobs;

use App\Models\MarketingWhatsAppMessage;
use App\Services\Marketing\WhatsAppManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps a copy of a file the customer sent.
 *
 * Meta's links expire within minutes, so the file is fetched as soon as the
 * message arrives and kept on the private disk; the inbox serves it from there
 * to people who may see the conversation.
 */
class StoreWhatsAppMediaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public int $messageId) {}

    public function handle(WhatsAppManager $manager): void
    {
        $message = MarketingWhatsAppMessage::query()->with('whatsappAccount')->find($this->messageId);
        $payload = $message?->payload ?? [];
        $raw = $payload[$message?->message_type] ?? null;

        if (! $message || ! $message->whatsappAccount || empty($raw['id']) || ! empty($payload['stored_media']['path'])) {
            return;
        }

        $file = $manager->driver($message->whatsappAccount->provider)->downloadMedia($message->whatsappAccount, $raw['id']);

        if ($file === null) {
            $this->fail(new \RuntimeException('The file could not be downloaded from WhatsApp.'));

            return;
        }

        $extension = match (strtolower(strtok($file['mime_type'], ';'))) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'audio/ogg' => 'ogg',
            'audio/mpeg' => 'mp3',
            'video/mp4' => 'mp4',
            default => 'bin',
        };

        $path = "whatsapp-media/{$message->organization_id}/{$message->id}.{$extension}";
        Storage::disk('local')->put($path, $file['body']);

        $message->update(['payload' => array_merge($payload, ['stored_media' => [
            'path' => $path,
            'mime_type' => $file['mime_type'],
            'filename' => $raw['filename'] ?? null,
        ]])]);
    }
}
