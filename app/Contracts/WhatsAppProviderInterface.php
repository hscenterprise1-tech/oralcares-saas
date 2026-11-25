<?php

namespace App\Contracts;

interface WhatsAppProviderInterface
{
    /**
     * Verify incoming webhook request signature or token challenge.
     */
    public function verifyWebhookChallenge(string $mode, string $token, string $challenge, string $expectedVerifyToken): ?string;

    /**
     * Send single outbound message to recipient phone number.
     */
    public function sendMessage(WhatsAppCredentials $account, string $recipientPhone, string $messageBody, array $options = []): array;

    /**
     * Send an approved WhatsApp template message (required for business-initiated
     * outbound messages outside the 24h customer-service window).
     *
     * @param  array<int, array<string, mixed>>  $components  Meta template component payload, e.g. body variables.
     */
    public function sendTemplateMessage(WhatsAppCredentials $account, string $recipientPhone, string $templateName, string $language, array $components = []): array;

    /**
     * Check/test connection with provider API using stored credentials.
     */
    public function testConnection(WhatsAppCredentials $account): bool;

    /**
     * How the provider rates this number and how many people it may message in a day.
     *
     * @return array{quality_rating: string|null, messaging_limit: int|null, messaging_tier: string|null}|null null when the provider could not be reached
     */
    public function fetchHealth(WhatsAppCredentials $account): ?array;

    /**
     * Upload a local file and send it as an image or document.
     *
     * @return array{success: bool, provider_message_id?: string, payload?: array<string, mixed>, error?: string}
     */
    public function sendMedia(WhatsAppCredentials $account, string $recipientPhone, string $absolutePath, string $mimeType, string $filename, ?string $caption = null): array;

    /**
     * Fetch the bytes of a file the customer sent.
     *
     * @return array{body: string, mime_type: string}|null null when it could not be fetched
     */
    public function downloadMedia(WhatsAppCredentials $account, string $mediaId): ?array;

    /**
     * Parse raw webhook payload into standardized internal events structure.
     */
    public function parseWebhookPayload(array $payload): array;

    /**
     * Fetch message templates from provider.
     */
    public function getTemplates(WhatsAppCredentials $account): array;

    /**
     * Submit a new message template to the provider for approval.
     *
     * @param  array{name: string, language: string, category: string, header?: string|null, body: string, footer?: string|null, buttons?: list<string>, examples?: list<string>}  $definition
     * @return array{id: string, status: string} Status is lowercase: `pending`, or `approved` where the provider is a sandbox.
     *
     * @throws \RuntimeException When the provider refuses the template.
     */
    public function createTemplate(WhatsAppCredentials $account, array $definition): array;

    /**
     * Delete a template at the provider, by name. Deleting removes every language of it.
     */
    public function deleteTemplate(WhatsAppCredentials $account, string $name): bool;
}
