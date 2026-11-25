<?php

use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppMessage;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * The header's message popup: the newest open conversations and the unread
 * count, without opening — and so without marking read — anything.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);
    Permission::findOrCreate('view-marketing', 'web');

    $this->org = Organization::factory()->create();
    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id,
        'phone_number_id' => '100000000000009',
        'business_account_id' => '200000000000009',
        'verified_name' => 'Popup Line',
        'display_phone_number' => '+919876543299',
        'access_token_encrypted' => encrypt('fake-token'),
        'webhook_verify_token_encrypted' => encrypt('fake-verify'),
        'status' => 'connected',
    ]);

    $this->marketer = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    $this->marketer->assignRole(Role::findByName('Sales Executive', 'web'));
    $this->marketer->givePermissionTo('view-marketing');
    $this->marketer->forgetCachedPermissions();
    $this->marketer = $this->marketer->fresh();

    $this->thread = function (string $name, int $unread, ?int $assignee = null): MarketingWhatsAppConversation {
        $number = random_int(10000000, 99999999);

        $contact = MarketingContact::create([
            'organization_id' => $this->org->id,
            'name' => $name,
            'phone' => "+9198{$number}",
            'normalized_phone' => "9198{$number}",
        ]);

        $conversation = MarketingWhatsAppConversation::create([
            'organization_id' => $this->org->id,
            'whatsapp_account_id' => $this->account->id,
            'contact_id' => $contact->id,
            'phone' => $contact->phone,
            'normalized_phone' => $contact->normalized_phone,
            'status' => 'open',
            'unread_count' => $unread,
            'assigned_user_id' => $assignee,
            'last_message_at' => now(),
        ]);

        MarketingWhatsAppMessage::create([
            'conversation_id' => $conversation->id,
            'whatsapp_account_id' => $this->account->id,
            'provider_message_id' => 'wamid.'.$conversation->id,
            'direction' => 'inbound',
            'body' => "Hello from {$name}",
        ]);

        return $conversation;
    };
});

it('lists the newest conversations with a preview and the unread count, and marks nothing read', function () {
    $waiting = ($this->thread)('Dr. Waiting', 3, $this->marketer->id);
    ($this->thread)('Dr. Quiet', 0, $this->marketer->id);

    $response = $this->actingAs($this->marketer)->getJson(route('company.marketing.conversations.recent'))->assertOk();

    expect($response->json('unread'))->toBe(1)
        ->and(collect($response->json('conversations'))->firstWhere('id', $waiting->id))->toMatchArray([
            'name' => 'Dr. Waiting',
            'unread_count' => 3,
            'preview' => 'Hello from Dr. Waiting',
            'from_us' => false,
        ])
        ->and($waiting->fresh()->unread_count)->toBe(3);
});

it('leaves out a conversation that is assigned to someone else', function () {
    $someoneElse = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    ($this->thread)('Dr. Theirs', 2, $someoneElse->id);

    $response = $this->actingAs($this->marketer)->getJson(route('company.marketing.conversations.recent'))->assertOk();

    expect($response->json('conversations'))->toBe([])
        ->and($response->json('unread'))->toBe(0);
});

it('is refused to someone without marketing access', function () {
    $rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    $rep->assignRole(Role::findByName('Sales Executive', 'web'));
    $rep->forgetCachedPermissions();

    $this->actingAs($rep->fresh())->getJson(route('company.marketing.conversations.recent'))->assertForbidden();
});
