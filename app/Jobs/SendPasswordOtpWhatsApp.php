<?php

namespace App\Jobs;

use App\Models\WhatsAppConnection;
use App\Services\Marketing\WhatsAppManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * A password code on OralCares' own WhatsApp number, using a Meta
 * authentication template. Encrypted in the queue, and never stored in the
 * message log, because the code opens the account.
 */
class SendPasswordOtpWhatsApp implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public string $phone, public string $code)
    {
        $this->onQueue(config('queue.queues.critical'));
    }

    public function handle(WhatsAppManager $whatsApp): void
    {
        $connection = WhatsAppConnection::query()->where('mode', WhatsAppConnection::SHARED)->whereNull('clinic_id')->active()->orderBy('id')->first();
        $template = (string) config('clinic_whatsapp.password_otp.template');

        if (! $connection || $template === '') {
            Log::warning('Password code not sent on WhatsApp: no active number or template.');

            return;
        }

        $text = [['type' => 'text', 'text' => $this->code]];
        $result = $whatsApp->driver('meta')->sendTemplateMessage($connection, $this->phone, $template, (string) config('clinic_whatsapp.password_otp.language'), [
            ['type' => 'body', 'parameters' => $text],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => $text],
        ]);

        if (! ($result['success'] ?? false)) {
            Log::warning('Password code not accepted by WhatsApp.', ['error' => $result['error'] ?? null]);
            $this->release($this->backoff);
        }
    }
}
