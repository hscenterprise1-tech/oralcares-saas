<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\MarketingContact;
use App\Support\CrmPermissions;
use App\Support\CrmScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Find a record from anywhere in the Company portal.
 *
 * The header's search promised "leads, deals, pages" but the palette behind it
 * only knew six CRM pages. This answers the record half: a deal, a customer
 * account or a marketing contact, by name, company or phone.
 *
 * Every group is gated twice, as the page it opens is. The reader must hold the
 * permission for the module, and each query goes through the same scope that
 * module's own list uses — a Sales Executive finds only the deals they may see,
 * not every deal in the book. A group the reader may not open is absent from
 * the response rather than empty, so its existence is not confirmed.
 */
class CompanySearchController extends Controller
{
    private const PER_GROUP = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2 || mb_strlen($term) > 80) {
            return response()->json(['results' => []]);
        }

        $user = $request->user();
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $prefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $results = [];

        if (CrmPermissions::check($user, 'view-leads')) {
            $deals = CrmScope::leads($user)
                ->where(function ($query) use ($like) {
                    $query->where('company_name', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like);
                })
                /* A name that starts with the term outranks one that merely contains it; newest within each. */
                ->orderByRaw('CASE WHEN company_name LIKE ? OR contact_name LIKE ? THEN 0 ELSE 1 END', [$prefix, $prefix])
                ->latest('id')
                ->limit(self::PER_GROUP)
                ->get(['id', 'company_name', 'contact_name', 'phone', 'city']);

            if ($deals->isNotEmpty()) {
                $results[] = [
                    'group' => 'Deals',
                    'all' => '/company/crm/deals?search='.rawurlencode($term),
                    'items' => $deals->map(fn ($deal) => [
                        'id' => "deal-{$deal->id}",
                        'label' => $deal->contact_name ?: $deal->company_name,
                        'hint' => collect([$deal->contact_name ? $deal->company_name : null, $deal->city, $deal->phone])->filter()->implode(' · '),
                        'href' => "/company/crm/leads/{$deal->id}",
                    ])->all(),
                ];
            }
        }

        if ($user->can('view-organizations')) {
            /*
             * The name matches anywhere in it — people search "dental", not the
             * start of a clinic's legal name — while the contact and e-mail keep
             * the indexed prefix match. Names that start with the term come first.
             */
            $accounts = CrmScope::customerAccounts($user)
                ->where(function ($query) use ($prefix, $like) {
                    $query->where('organizations.name', 'like', $like)
                        ->orWhere('organizations.contact_person', 'like', $prefix)
                        ->orWhere('organizations.email', 'like', $prefix);
                })
                ->orderByRaw('CASE WHEN organizations.name LIKE ? THEN 0 ELSE 1 END', [$prefix])
                ->orderBy('organizations.name')
                ->limit(self::PER_GROUP)
                ->get(['organizations.id', 'organizations.name', 'organizations.contact_person', 'organizations.city']);

            if ($accounts->isNotEmpty()) {
                $results[] = [
                    'group' => 'Customers',
                    'all' => '/company/customer-success/accounts?search='.rawurlencode($term),
                    'items' => $accounts->map(fn ($account) => [
                        'id' => "account-{$account->id}",
                        'label' => $account->name,
                        'hint' => collect([$account->contact_person, $account->city])->filter()->implode(' · '),
                        'href' => "/company/customer-success/accounts/{$account->id}",
                    ])->all(),
                ];
            }
        }

        if ($user->can('view-marketing')) {
            $contacts = MarketingContact::query()
                ->when($user->organization_id, fn ($query, $organizationId) => $query->where('organization_id', $organizationId))
                ->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('normalized_phone', 'like', $like);
                })
                ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [$prefix])
                ->limit(self::PER_GROUP)
                ->get(['id', 'name', 'phone', 'city']);

            if ($contacts->isNotEmpty()) {
                $results[] = [
                    'group' => 'Contacts',
                    'all' => '/company/marketing/contacts?search='.rawurlencode($term),
                    'items' => $contacts->map(fn ($contact) => [
                        'id' => "contact-{$contact->id}",
                        'label' => $contact->name ?: $contact->phone,
                        'hint' => collect([$contact->phone, $contact->city])->filter()->implode(' · '),
                        'href' => "/company/marketing/contacts/{$contact->id}",
                    ])->all(),
                ];
            }
        }

        return response()->json(['results' => $results]);
    }
}
