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
