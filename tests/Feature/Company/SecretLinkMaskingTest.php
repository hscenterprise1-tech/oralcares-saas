<?php

declare(strict_types=1);

use App\Models\MarketingWhatsAppMessage;

it('hides sign-in links from screens and keeps them for sending', function (string $link) {
    $message = new MarketingWhatsAppMessage(['body' => "Set your password: {$link} today.", 'payload' => ['variables' => [$link]]]);

    expect($message->safeBody())->toBe('Set your password: [private link hidden] today.')
        ->and($message->toArray()['body'])->not->toContain($link)
        ->and($message->toArray()['payload']['variables'][0])->toBe('[private link hidden]')
        ->and($message->body)->toContain($link);
})->with([
    'https://app.example.test/clinic/password/setup/abc123',
    'https://app.example.test/clinic/password/reset/abc123',
    'http://127.0.0.1:8001/reset-password/abc123?email=a%40b.in',
    'https://app.example.test/clinic/owner-invitations/accept/abc123',
    'https://app.example.test/employee/accept-invitation/abc123',
]);

it('leaves ordinary links readable', function () {
    expect(MarketingWhatsAppMessage::withoutSecretLinks('See https://oralcares.in/pricing'))->toBe('See https://oralcares.in/pricing');
});
