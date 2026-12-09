<?php

namespace App\Services\Marketing\Providers;

use App\Contracts\WhatsAppCredentials;
use App\Contracts\WhatsAppProviderInterface;
use App\Support\MetaSandbox;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MetaWhatsAppProvider implements WhatsAppProviderInterface
{
    private const NOT_CONNECTED = 'This WhatsApp number is not connected: its access token or account ID is missing.';

    /**
     * Get configurable API version from config or fallback.
     */
    protected function getApiVersion(): string
    {
        return config('services.meta_whatsapp.api_version', 'v18.0');
    }

    /**
     * Verify Meta Webhook Hub Challenge.
     */
    public function verifyWebhookChallenge(string $mode, string $token, string $challenge, string $expectedVerifyToken): ?string
    {
        if ($mode === 'subscribe' && ! empty($token) && ! empty($expectedVerifyToken) && $token === $expectedVerifyToken) {
            return $challenge;
        }

        return null;
    }

    /**
     * Send outbound message via Meta Cloud API using configured API version.
     */
    public function sendMessage(WhatsAppCredentials $account, string $recipientPhone, string $messageBody, array $options = []): array
    {
        $token = $account->whatsAppAccessToken();
        $phoneNumberId = $account->whatsAppPhoneNumberId();

        if ($this->sandboxFor($token, $phoneNumberId)) {
            $fakeMessageId = 'wamid.HBgL'.Str::random(24);

            return [
                'success' => true,
                'provider_message_id' => $fakeMessageId,
                'status' => 'sent',
                'payload' => ['fake' => true, 'body' => $messageBody],
            ];
        }

        if (empty($token) || empty($phoneNumberId)) {
            return ['success' => false, 'error' => self::NOT_CONNECTED];
        }

        try {
            $version = $this->getApiVersion();
            $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";

            $response = Http::withToken($token)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipientPhone,
                    'type' => 'text',
                    'text' => [
                        'preview_url' => false,
                        'body' => $messageBody,
                    ],
                ]);

            if ($response->successful()) {
                $json = $response->json();
                $providerMsgId = $json['messages'][0]['id'] ?? ('wamid.'.Str::random(20));

                return [
                    'success' => true,
                    'provider_message_id' => $providerMsgId,
                    'status' => 'sent',
                    'payload' => $json,
                ];
            }

            if ($response->status() === 429 || ($response->json()['error']['code'] ?? null) == 130429) {
                $retryAfter = (int) ($response->header('Retry-After') ?: 60);

                Log::warning('Meta WhatsApp API Rate Limit hit', [
                    'account' => $account->whatsAppLogKey(),
                    'phone' => $recipientPhone,
                    'retry_after' => $retryAfter,
                ]);

                return [
                    'success' => false,
                    'rate_limited' => true,
                    'retry_after' => $retryAfter,
                    'error' => 'Meta WhatsApp API rate limit reached (HTTP 429)',
                ];
            }

            Log::error('Meta WhatsApp API error response', [
                'status' => $response->status(),
                'error' => $response->json()['error'] ?? 'Unknown error',
            ]);

            return [
                'success' => false,
                'error' => $response->json()['error']['message'] ?? 'Failed to send message via Meta WhatsApp API',
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp API Exception: '.$e->getMessage());

            return [
                'success' => false,
                'error' => 'Network error connecting to Meta WhatsApp API',
            ];
        }
    }

    /**
     * Send an approved WhatsApp template message via Meta Cloud API.
     */
    public function sendTemplateMessage(WhatsAppCredentials $account, string $recipientPhone, string $templateName, string $language, array $components = []): array
    {
        $token = $account->whatsAppAccessToken();
        $phoneNumberId = $account->whatsAppPhoneNumberId();

        if ($this->sandboxFor($token, $phoneNumberId)) {
            $fakeMessageId = 'wamid.HBgL'.Str::random(24);

            return [
                'success' => true,
                'provider_message_id' => $fakeMessageId,
                'status' => 'sent',
                'payload' => ['fake' => true, 'template' => $templateName],
            ];
        }

        if (empty($token) || empty($phoneNumberId)) {
            return ['success' => false, 'error' => self::NOT_CONNECTED];
        }

        try {
            $version = $this->getApiVersion();
            $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";

            $response = Http::withToken($token)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipientPhone,
                    'type' => 'template',
                    'template' => [
                        'name' => $templateName,
                        'language' => ['code' => $language],
                        'components' => $components,
                    ],
                ]);

            if ($response->successful()) {
                $json = $response->json();
                $providerMsgId = $json['messages'][0]['id'] ?? ('wamid.'.Str::random(20));

                return [
                    'success' => true,
                    'provider_message_id' => $providerMsgId,
                    'status' => 'sent',
                    'payload' => $json,
                ];
            }

            if ($response->status() === 429 || ($response->json()['error']['code'] ?? null) == 130429) {
                $retryAfter = (int) ($response->header('Retry-After') ?: 60);

                return [
                    'success' => false,
                    'rate_limited' => true,
                    'retry_after' => $retryAfter,
                    'error' => 'Meta WhatsApp API rate limit reached (HTTP 429)',
                ];
            }

            Log::error('Meta WhatsApp template send error response', [
                'status' => $response->status(),
                'error' => $response->json()['error'] ?? 'Unknown error',
            ]);

            return [
                'success' => false,
                'error' => $response->json()['error']['message'] ?? 'Failed to send template message via Meta WhatsApp API',
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp template send exception: '.$e->getMessage());

            return [
                'success' => false,
                'error' => 'Network error connecting to Meta WhatsApp API',
            ];
        }
    }

    /**
     * Test connection credentials against Meta Graph API.
     */
    public function testConnection(WhatsAppCredentials $account): bool
    {
        $token = $account->whatsAppAccessToken();
        $phoneNumberId = $account->whatsAppPhoneNumberId();

        if (empty($token) || empty($phoneNumberId)) {
            return false;
        }

        if ($this->sandboxFor($token, $phoneNumberId)) {
            return true;
        }

        try {
            $version = $this->getApiVersion();
            $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}";
            $response = Http::withToken($token)->get($url);

            return $response->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Upload a file to Meta, then send it to the customer as an image or document.
     */
    public function sendMedia(WhatsAppCredentials $account, string $recipientPhone, string $absolutePath, string $mimeType, string $filename, ?string $caption = null): array
    {
        $token = $account->whatsAppAccessToken();
        $phoneNumberId = $account->whatsAppPhoneNumberId();
        $kind = str_starts_with($mimeType, 'image/') ? 'image' : 'document';

        if ($this->sandboxFor($token, $phoneNumberId)) {
            return [
                'success' => true,
                'provider_message_id' => 'wamid.HBgL'.Str::random(24),
                'payload' => ['fake' => true, 'kind' => $kind, 'filename' => $filename],
            ];
        }

        if (empty($token) || empty($phoneNumberId)) {
            return ['success' => false, 'error' => self::NOT_CONNECTED];
        }

        try {
            $version = $this->getApiVersion();

            $upload = Http::withToken($token)->timeout(60)
                ->attach('file', file_get_contents($absolutePath), $filename, ['Content-Type' => $mimeType])
                ->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/media", [
                    'messaging_product' => 'whatsapp',
                    'type' => $mimeType,
                ]);

            if (! $upload->successful() || ! $upload->json('id')) {
                return ['success' => false, 'error' => $upload->json('error.message') ?? 'Meta did not accept the file.'];
            }

            $media = ['id' => $upload->json('id')];
            if ($kind === 'document') {
                $media['filename'] = $filename;
            }
            if ($caption !== null && $caption !== '') {
                $media['caption'] = $caption;
            }

            $response = Http::withToken($token)->timeout(30)->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipientPhone,
                'type' => $kind,
                $kind => $media,
            ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'provider_message_id' => $response->json('messages.0.id') ?? ('wamid.'.Str::random(20)),
                    'payload' => $response->json(),
                ];
            }

            return ['success' => false, 'error' => $response->json('error.message') ?? 'Failed to send the file via Meta WhatsApp API'];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp media send exception: '.$e->getMessage());

            return ['success' => false, 'error' => 'Network error connecting to Meta WhatsApp API'];
        }
    }

    /**
     * Resolve a media id to its short-lived URL, then download the bytes.
     */
    public function downloadMedia(WhatsAppCredentials $account, string $mediaId): ?array
    {
        $token = $account->whatsAppAccessToken();

        if (empty($token) || (MetaSandbox::enabled() && str_contains($token, 'test_token'))) {
            return null;
        }

        try {
            $version = $this->getApiVersion();
            $meta = Http::withToken($token)->timeout(20)->get("https://graph.facebook.com/{$version}/{$mediaId}");

            if (! $meta->successful() || ! $meta->json('url')) {
                return null;
            }

            $file = Http::withToken($token)->timeout(60)->get($meta->json('url'));

            if (! $file->successful()) {
                return null;
            }

            return ['body' => $file->body(), 'mime_type' => (string) ($meta->json('mime_type') ?? $file->header('Content-Type'))];
        } catch (\Throwable $e) {
            Log::warning('Meta WhatsApp media download failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Quality rating and daily messaging limit from the Graph API.
     *
     * Meta expresses the limit as a tier name (TIER_1K, TIER_10K, TIER_100K,
     * TIER_UNLIMITED); it is turned into the number of people a day here so
     * the screen never has to know Meta's vocabulary.
     */
    public function fetchHealth(WhatsAppCredentials $account): ?array
    {
        $token = $account->whatsAppAccessToken();
        $phoneNumberId = $account->whatsAppPhoneNumberId();

        if (empty($token) || empty($phoneNumberId)) {
            return null;
        }

        if ($this->sandboxFor($token, $phoneNumberId)) {
            return ['quality_rating' => 'GREEN', 'messaging_limit' => 1000, 'messaging_tier' => 'TIER_1K'];
        }

        try {
            $version = $this->getApiVersion();
            $response = Http::withToken($token)->timeout(15)->get(
                "https://graph.facebook.com/{$version}/{$phoneNumberId}",
                ['fields' => 'quality_rating,messaging_limit_tier']
            );

            if (! $response->successful()) {
                return null;
            }

            $tier = $response->json('messaging_limit_tier');

            return [
                'quality_rating' => $response->json('quality_rating'),
                'messaging_limit' => match ($tier) {
                    'TIER_50' => 50,
                    'TIER_250' => 250,
                    'TIER_500' => 500,
                    'TIER_1K' => 1000,
                    'TIER_2K' => 2000,
                    'TIER_10K' => 10000,
                    'TIER_100K' => 100000,
                    default => null,
                },
                'messaging_tier' => $tier,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Parse raw Meta WhatsApp webhook payload into standardized events.
     */
    public function parseWebhookPayload(array $payload): array
    {
        $events = [];

        $entries = $payload['entry'] ?? [];
        foreach ($entries as $entry) {
            $changes = $entry['changes'] ?? [];
            foreach ($changes as $change) {
                $value = $change['value'] ?? [];

                // 1. Incoming Messages
                $messages = $value['messages'] ?? [];
                foreach ($messages as $msg) {
                    $senderPhone = $msg['from'] ?? '';
                    $msgType = $msg['type'] ?? 'text';
                    $msgId = $msg['id'] ?? ('wamid.inc.'.Str::random(16));

                    $buttonId = null;
                    $buttonTitle = null;

                    if ($msgType === 'interactive' && ($msg['interactive']['type'] ?? null) === 'button_reply') {
                        // Tap on a quick-reply button attached to a template we sent.
                        $buttonId = $msg['interactive']['button_reply']['id'] ?? null;
                        $buttonTitle = $msg['interactive']['button_reply']['title'] ?? null;
                        $body = $buttonTitle ?? '';
                    } elseif ($msgType === 'button') {
                        /*
                         * A tap on a quick-reply button of a *template* arrives as
                         * `type: button`, not as an interactive reply — that shape is
                         * only for buttons on session messages. The payload is what
                         * was set when the template was sent, and Meta falls back to
                         * the button's own text when none was.
                         */
                        $buttonTitle = $msg['button']['text'] ?? null;
                        $buttonId = $msg['button']['payload'] ?? $buttonTitle;
                        $body = $buttonTitle ?? '';
                    } else {
                        $body = $msg['text']['body'] ?? ($msg[$msgType]['caption'] ?? ($msg['caption'] ?? ''));
                    }

                    $media = null;
                    if (in_array($msgType, ['image', 'document', 'audio', 'video', 'sticker'], true) && ! empty($msg[$msgType]['id'])) {
                        $media = [
                            'id' => $msg[$msgType]['id'],
                            'mime_type' => $msg[$msgType]['mime_type'] ?? null,
                            'filename' => $msg[$msgType]['filename'] ?? null,
                        ];
                    }

                    $events[] = [
                        'event_type' => 'message.received',
                        'provider_event_id' => 'evt_'.$msgId,
                        'provider_message_id' => $msgId,
                        'phone' => $senderPhone,
                        'message_type' => $msgType,
                        'body' => $body,
                        'button_id' => $buttonId,
                        'button_title' => $buttonTitle,
                        'media' => $media,
                        /* Present when the chat was opened from a Meta click-to-WhatsApp ad. */
                        'referral' => is_array($msg['referral'] ?? null) ? $msg['referral'] : null,
                        'timestamp' => $msg['timestamp'] ?? time(),
                        'raw' => $msg,
                    ];
                }

                // 2. Status Updates (sent, delivered, read, failed)
                $statuses = $value['statuses'] ?? [];
                foreach ($statuses as $st) {
                    $msgId = $st['id'] ?? '';
                    $status = $st['status'] ?? 'sent';
                    $recipientPhone = $st['recipient_id'] ?? '';
                    $timestamp = $st['timestamp'] ?? time();
                    $errors = $st['errors'] ?? [];

                    $events[] = [
                        'event_type' => 'message.'.$status,
                        'provider_event_id' => 'evt_st_'.$msgId.'_'.$status,
                        'provider_message_id' => $msgId,
                        'phone' => $recipientPhone,
                        'status' => $status,
                        'failure_reason' => ! empty($errors) ? ($errors[0]['title'] ?? 'Failed') : null,
                        'timestamp' => $timestamp,
                        'raw' => $st,
                    ];
                }
            }
        }

        return $events;
    }

    /**
     * Fetch message templates from Meta Graph API or return sample templates in sandbox test mode.
     */
    public function getTemplates(WhatsAppCredentials $account): array
    {
        $token = $account->whatsAppAccessToken();
        $wabaId = $account->whatsAppBusinessAccountId();

        if ($this->sandboxFor($token, $wabaId)) {
            return [
                [
                    'id' => 'tmpl_101_intro',
                    'name' => 'oralcares_intro_demo',
                    'language' => 'en',
                    'category' => 'MARKETING',
                    'status' => 'approved',
                    'body' => 'Hello {{1}}, welcome to OralCares Enterprise Clinic Software. Schedule your live demo today!',
                    'header_type' => 'text',
                    'header_content' => 'Special Clinic Offer',
                    'footer' => 'OralCares SaaS',
                    'variables' => ['1'],
                    'buttons' => [
                        ['type' => 'QUICK_REPLY', 'text' => 'Interested'],
                        ['type' => 'QUICK_REPLY', 'text' => 'Not Interested'],
                    ],
                ],
                [
                    'id' => 'tmpl_102_followup',
                    'name' => 'dental_clinic_followup',
                    'language' => 'en',
                    'category' => 'MARKETING',
                    'status' => 'approved',
                    'body' => 'Dear Dr. {{1}}, thank you for discussing {{2}} with OralCares. Click here to upgrade your practice!',
                    'header_type' => null,
                    'header_content' => null,
                    'footer' => 'OralCares Team',
                    'variables' => ['1', '2'],
                ],
            ];
        }

        if (empty($token) || empty($wabaId)) {
            return [];
        }

        try {
            $version = $this->getApiVersion();
            $url = "https://graph.facebook.com/{$version}/{$wabaId}/message_templates";
            $response = Http::withToken($token)->get($url);

            if ($response->successful()) {
                $data = $response->json()['data'] ?? [];
                $templates = [];

                foreach ($data as $t) {
                    $bodyText = '';
                    $variables = [];
                    $headerType = null;
                    $headerContent = null;
                    $footer = null;
                    $buttons = [];

                    foreach ($t['components'] ?? [] as $comp) {
                        if ($comp['type'] === 'BODY') {
                            $bodyText = $comp['text'] ?? '';
                            preg_match_all('/\{\{(\d+)\}\}/', $bodyText, $matches);
                            $variables = array_values(array_unique($matches[1] ?? []));
                        } elseif ($comp['type'] === 'HEADER') {
                            $headerType = strtolower($comp['format'] ?? 'text');
                            $headerContent = $comp['text'] ?? null;
                        } elseif ($comp['type'] === 'FOOTER') {
                            $footer = $comp['text'] ?? null;
                        } elseif ($comp['type'] === 'BUTTONS') {
                            foreach ($comp['buttons'] ?? [] as $btn) {
                                $buttons[] = [
                                    'type' => $btn['type'] ?? 'QUICK_REPLY',
                                    'text' => $btn['text'] ?? '',
                                ];
                            }
                        }
                    }

                    $templates[] = [
                        'id' => $t['id'] ?? null,
                        'name' => $t['name'] ?? '',
                        'language' => $t['language'] ?? 'en',
                        'category' => $t['category'] ?? 'MARKETING',
                        'status' => strtolower($t['status'] ?? 'approved'),
                        'body' => $bodyText,
                        'header_type' => $headerType,
                        'header_content' => $headerContent,
                        'footer' => $footer,
                        'buttons' => $buttons,
                        'variables' => $variables,
                        'raw' => $t,
                    ];
                }

                return $templates;
            }

            return [];
        } catch (\Throwable $e) {
            Log::error('Failed to fetch Meta WhatsApp templates: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Submit a template to Meta for review.
     *
     * Without real credentials this is a sandbox, like every other call here:
     * the template comes back approved at once so the flows built on it can be
     * exercised on a development machine. Against Meta it comes back pending
     * and only a later sync says whether it was approved.
     */
    public function createTemplate(WhatsAppCredentials $account, array $definition): array
    {
        $token = $account->whatsAppAccessToken();
        $wabaId = $account->whatsAppBusinessAccountId();

        if ($this->sandboxFor($token, $wabaId)) {
            return ['id' => 'sandbox_'.Str::lower(Str::random(12)), 'status' => 'approved'];
        }

        if (empty($token) || empty($wabaId)) {
            throw new \RuntimeException(self::NOT_CONNECTED);
        }

        $components = [];

        if (! empty($definition['header'])) {
            $components[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $definition['header']];
        }

        $body = ['type' => 'BODY', 'text' => $definition['body']];

        if (! empty($definition['examples'])) {
            /* Meta refuses a template with variables and no sample values. */
            $body['example'] = ['body_text' => [array_values($definition['examples'])]];
        }

        $components[] = $body;

        if (! empty($definition['footer'])) {
            $components[] = ['type' => 'FOOTER', 'text' => $definition['footer']];
        }

        if (! empty($definition['buttons'])) {
            $components[] = [
                'type' => 'BUTTONS',
                'buttons' => array_map(fn (string $text) => ['type' => 'QUICK_REPLY', 'text' => $text], $definition['buttons']),
            ];
        }

        $response = Http::withToken($token)->timeout(20)->post(
            "https://graph.facebook.com/{$this->getApiVersion()}/{$wabaId}/message_templates",
            [
                'name' => $definition['name'],
                'language' => $definition['language'],
                'category' => strtoupper($definition['category']),
                'components' => $components,
            ],
        );

        if ($response->failed() || ! $response->json('id')) {
            throw new \RuntimeException(
                $response->json('error.error_user_msg')
                    ?? $response->json('error.message')
                    ?? 'Meta refused the template.'
            );
        }

        return ['id' => (string) $response->json('id'), 'status' => strtolower((string) ($response->json('status') ?? 'pending'))];
    }

    public function deleteTemplate(WhatsAppCredentials $account, string $name): bool
    {
        $token = $account->whatsAppAccessToken();
        $wabaId = $account->whatsAppBusinessAccountId();

        if ($this->sandboxFor($token, $wabaId)) {
            return true;
        }

        if (empty($token) || empty($wabaId)) {
            return false;
        }

        $response = Http::withToken($token)->timeout(20)->delete(
            "https://graph.facebook.com/{$this->getApiVersion()}/{$wabaId}/message_templates",
            ['name' => $name],
        );

        return $response->successful();
    }

    /** Whether this call is answered by the sandbox: it is on, and the credentials are placeholders. */
    private function sandboxFor(?string $token, ?string $id): bool
    {
        return MetaSandbox::enabled() && (empty($token) || empty($id) || str_contains($token, 'test_token'));
    }
}
