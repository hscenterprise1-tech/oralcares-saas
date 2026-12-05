<?php

use App\Models\MarketingCampaignRecipient;

/** The model is exercised without a campaign: only the timestamps are under test. */
function recipientAt(string $status, array $attributes = []): MarketingCampaignRecipient
{
    $recipient = Mockery::mock(MarketingCampaignRecipient::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $recipient->shouldReceive('save')->andReturnTrue();
    $recipient->shouldReceive('dispatchCampaignEvent');
    $recipient->forceFill(['status' => $status] + $attributes);
    $recipient->exists = true;

    return $recipient;
}

it('counts a read message as delivered when no delivery receipt came', function () {
    $recipient = recipientAt('sent');

    $recipient->markRead();

    expect($recipient->delivered_at)->not->toBeNull()->and($recipient->read_at)->not->toBeNull();
});

it('counts an answered message as delivered and read, keeping reported times', function () {
    $deliveredAt = now()->subHour()->startOfSecond();
    $recipient = recipientAt('delivered', ['delivered_at' => $deliveredAt]);

    $recipient->markReplied();

    expect($recipient->delivered_at->equalTo($deliveredAt))->toBeTrue()
        ->and($recipient->read_at)->not->toBeNull()
        ->and($recipient->replied_at)->not->toBeNull();
});
