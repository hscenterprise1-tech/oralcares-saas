<?php

use App\Jobs\StoreWhatsAppMediaJob;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppMessage;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\WhatsAppManager;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');

    $this->org = Organization::factory()->provider()->create();
    $this->rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->rep);

    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '9990001111', 'status' => 'connected',
        'access_token_encrypted' => Crypt::encryptString('real-token'),
    ]);
    $contact = MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Dr. Rahul', 'phone' => '9876543210',
        'normalized_phone' => '9876543210', 'marketing_status' => 'active',
    ]);
    $this->conversation = MarketingWhatsAppConversation::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $this->account->id, 'contact_id' => $contact->id,
        'phone' => '9876543210', 'normalized_phone' => '9876543210', 'assigned_user_id' => $this->rep->id,
    ]);
});

function inboundPicture(string $id = 'wamid.Pic1')
{
    return test()->postJson(route('webhooks.whatsapp.handle'), ['entry' => [['changes' => [['value' => [
        'metadata' => ['phone_number_id' => '9990001111'],
        'messages' => [['from' => '919876543210', 'id' => $id, 'timestamp' => time(), 'type' => 'image',
            'image' => ['id' => 'media-77', 'mime_type' => 'image/jpeg', 'caption' => 'Our clinic front']]],
    ]]]]]]);
}

it('queues the download of a picture the customer sends and keeps its caption', function () {
    Bus::fake([StoreWhatsAppMediaJob::class]);

    inboundPicture()->assertOk();

    $message = MarketingWhatsAppMessage::where('provider_message_id', 'wamid.Pic1')->firstOrFail();
    expect($message->message_type)->toBe('image')->and($message->body)->toBe('Our clinic front')
        ->and($message->media['available'])->toBeFalse();
    Bus::assertDispatched(StoreWhatsAppMediaJob::class, fn ($job) => $job->messageId === $message->id);
});

it('downloads and stores the file, then serves it to a person who can see the conversation', function () {
    Http::fake([
        'graph.facebook.com/*/media-77' => Http::response(['url' => 'https://lookaside.example/file', 'mime_type' => 'image/jpeg']),
        'lookaside.example/*' => Http::response('JPEGBYTES', 200, ['Content-Type' => 'image/jpeg']),
    ]);
    Bus::fake([StoreWhatsAppMediaJob::class]);
    inboundPicture();
    $message = MarketingWhatsAppMessage::firstOrFail();

    (new StoreWhatsAppMediaJob($message->id))->handle(app(WhatsAppManager::class));

    $message->refresh();
    expect($message->media['available'])->toBeTrue();
    Storage::disk('local')->assertExists($message->payload['stored_media']['path']);

    $this->actingAs($this->rep)->get($message->media['url'])->assertOk()->assertHeader('content-type', 'image/jpeg');
});

it('does not serve a stored file to another organisation', function () {
    Bus::fake([StoreWhatsAppMediaJob::class]);
    inboundPicture();
    $message = MarketingWhatsAppMessage::firstOrFail();
    Storage::disk('local')->put('whatsapp-media/x.jpg', 'bytes');
    $message->update(['payload' => array_merge($message->payload, ['stored_media' => ['path' => 'whatsapp-media/x.jpg', 'mime_type' => 'image/jpeg', 'filename' => null]])]);

    $other = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => Organization::factory()->create()->id]);
    grantMarketingPermissions($other);

    $this->actingAs($other)->get(route('company.marketing.conversations.media', [$this->conversation->id, $message->id]))->assertNotFound();
});

it('sends a picture with a caption and keeps a copy for the inbox', function () {
    $this->account->update(['access_token_encrypted' => Crypt::encryptString('test_token_sandbox')]);

    $this->actingAs($this->rep)->post(route('company.marketing.conversations.reply', $this->conversation->id), [
        'message' => 'Here is the brochure',
        'attachment' => UploadedFile::fake()->createWithContent('brochure.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')),
    ])->assertSessionHas('success');

    $message = MarketingWhatsAppMessage::where('direction', 'outbound')->firstOrFail();
    expect($message->message_type)->toBe('image')->and($message->body)->toBe('Here is the brochure')
        ->and($message->media['available'])->toBeTrue();
    Storage::disk('local')->assertExists($message->payload['stored_media']['path']);
});

it('refuses a file type that is not a picture or a PDF, and one that is too large', function () {
    $this->actingAs($this->rep)->post(route('company.marketing.conversations.reply', $this->conversation->id), [
        'attachment' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream'),
    ])->assertSessionHasErrors('attachment');

    $this->actingAs($this->rep)->post(route('company.marketing.conversations.reply', $this->conversation->id), [
        'attachment' => UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf'),
    ])->assertSessionHasErrors('attachment');
});

it('still requires text when there is no attachment', function () {
    $this->actingAs($this->rep)->post(route('company.marketing.conversations.reply', $this->conversation->id), [])
        ->assertSessionHasErrors('message');
});
