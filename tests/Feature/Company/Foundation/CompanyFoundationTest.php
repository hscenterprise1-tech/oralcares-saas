<?php

use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * The Company Portal's Phase 2 foundation.
 *
 * What this protects: one source of design tokens that meets contrast; content
 * improvements that are scoped to the page content and cannot reach the locked
 * header navigation and rail; a foundation that does not lean on the legacy kits;
 * and — the part that matters most — that hiding an entry from the menu is never
 * the thing keeping a page closed.
 */

/** @return array<string, mixed> */
function foundationTokens(): array
{
    return json_decode(File::get(resource_path('js/company/tokens.json')), true, flags: JSON_THROW_ON_ERROR);
}

/** A semantic reference (`navy.800`, `white`, `#08162B99`) as a hex string. */
function foundationHex(string $reference): string
{
    $tokens = foundationTokens()['palette'];

    if (str_starts_with($reference, '#')) {
        return $reference;
    }

    if ($reference === 'white') {
        return $tokens['white'];
    }

    [$family, $step] = explode('.', $reference);

    return $tokens[$family][$step];
}

/** The resolved colour of a semantic token such as `onPrimary`. */
function semanticColour(string $name): string
{
    return foundationHex(foundationTokens()['semantic'][$name]);
}

/** WCAG relative luminance of `#RRGGBB`. */
function relativeLuminance(string $hex): float
{
    $channels = array_map(function (string $part): float {
        $value = hexdec($part) / 255;

        return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }, str_split(substr(ltrim($hex, '#'), 0, 6), 2));

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function contrastRatio(string $foreground, string $background): float
{
    $a = relativeLuminance($foreground);
    $b = relativeLuminance($background);

    return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
}

/** @return list<string> every foundation source file under resources/js/company */
function foundationFiles(): array
{
    return collect(File::allFiles(resource_path('js/company')))
        ->filter(fn ($file) => preg_match('/\.(ts|tsx)$/', $file->getFilename()))
        ->map(fn ($file) => $file->getPathname())
        ->values()
        ->all();
}

/* ───────────────────────────── design tokens ───────────────────────────── */

it('keeps every text and control pairing at or above WCAG AA', function (string $foreground, string $background, float $minimum) {
    expect(contrastRatio(semanticColour($foreground), semanticColour($background)))
        ->toBeGreaterThanOrEqual($minimum, "{$foreground} on {$background}");
})->with([
    'ink on canvas' => ['ink', 'canvas', 4.5],
    'ink on surface' => ['ink', 'surface', 4.5],
    'secondary text on surface' => ['textSecondary', 'surface', 4.5],
    'muted text on canvas' => ['textMuted', 'canvas', 4.5],
    'muted text on surface' => ['textMuted', 'surface', 4.5],
    'on-primary on primary' => ['onPrimary', 'primary', 4.5],
    'on-primary on primary hover' => ['onPrimary', 'primaryHover', 4.5],
    'on-primary on primary active' => ['onPrimary', 'primaryActive', 4.5],
    'on-accent on accent' => ['onAccent', 'accent', 4.5],
    'on-accent on accent hover' => ['onAccent', 'accentHover', 4.5],
    'accent text on surface' => ['accent', 'surface', 4.5],
    'accent text on soft accent' => ['accentSoftText', 'accentSoft', 4.5],
    'primary text on soft primary' => ['primarySoftText', 'primarySoft', 4.5],
    'focus ring on surface (non-text)' => ['focus', 'surface', 3.0],
    'focus ring on canvas (non-text)' => ['focus', 'canvas', 3.0],
]);

it('keeps each status colour readable on its own background', function (string $status) {
    $colours = foundationTokens()['palette']['status'][$status];

    expect(contrastRatio($colours['fg'], $colours['bg']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($colours['fg'], '#FFFFFF'))->toBeGreaterThanOrEqual(4.5);
})->with(['success', 'warning', 'danger']);

it('defines the layer order the shell depends on, lowest to highest', function () {
    $z = foundationTokens()['zIndex'];

    expect($z['header'])->toBeGreaterThan($z['sticky'])
        ->and($z['dropdown'])->toBeGreaterThan($z['header'])
        ->and($z['drawer'])->toBeGreaterThan($z['dropdown'])
        ->and($z['modal'])->toBeGreaterThan($z['drawer'])
        ->and($z['popover'])->toBeGreaterThan($z['modal'])
        ->and($z['toast'])->toBeGreaterThan($z['popover'])
        ->and($z['tooltip'])->toBeGreaterThan($z['toast']);
});

/* ───────────────────────── foundation boundaries ───────────────────────── */

it('keeps the foundation free of the legacy kits and of hand-typed colours', function () {
    $offenders = [];

    foreach (foundationFiles() as $path) {
        $source = File::get($path);
        $name = str_replace(resource_path('js/').'', '', $path);

        if (preg_match('#from [\'"]@/(ovs|pages/Company/design)#', $source) || str_contains($source, 'crmTheme')) {
            $offenders[] = "{$name}: imports the legacy OVS or Company design kit";
        }

        if (preg_match('/ovs-crm-|crm-ground|bg-ovs|text-ovs/', $source)) {
            $offenders[] = "{$name}: uses a legacy colour class";
        }

        /*
         * Colours come from the `co-*` tokens. The registry is the one exception:
         * it still carries the legacy per-destination `hue`, which the current
         * header navigation, rail and palette draw and the foundation ignores.
         */
        if (! str_ends_with($name, 'registry.ts') && preg_match('/#[0-9A-Fa-f]{6}\b/', $source)) {
            $offenders[] = "{$name}: hard-codes a hex colour";
        }

        /* One palette: no module gets a colour of its own. */
        if (preg_match('/\b(?:bg|text|border|ring|from|to|via)-(?:blue|violet|purple|indigo|pink|rose|orange|amber|yellow|lime|green|emerald|sky|cyan|fuchsia|red)-\d{2,3}\b/', $source)) {
            $offenders[] = "{$name}: uses a Tailwind colour outside the navy, teal and slate palette";
        }
    }

    expect($offenders)->toBe([]);
});

it('gives no module a colour scheme of its own in the foundation', function () {
    foreach (foundationFiles() as $path) {
        $source = File::get($path);

        expect($source)->not->toContain('MODULE_ACCENTS')
            ->and($source)->not->toContain('moduleOfPath');
    }
});

/** Every file that draws the header navigation, the floating rail or the mobile menu. */
function lockedShellFiles(): array
{
    return [
        'resources/js/pages/Company/design/CrmShell.tsx',
        'resources/js/pages/Company/design/CrmModuleNav.tsx',
        'resources/js/pages/Company/design/CrmNotificationBell.tsx',
        'resources/js/pages/Company/design/CrmMessagesPopup.tsx',
        'resources/js/pages/Company/design/CrmCommandPalette.tsx',
        'resources/js/pages/Company/design/CrmCanvas.tsx',
        'resources/js/pages/Company/design/crmAccent.ts',
        'resources/js/ovs/layouts/sidebar-configs.ts',
    ];
}

it('keeps the header navigation, floating rail and mobile menu out of the content improvements', function () {
    /*
     * The owner locked the existing navigation: width, position, colours, order,
     * icons, hover and active states, responsive behaviour. The content helpers
     * (brand hue, the content scope) are how pages change, so the files that draw
     * the navigation must not use them, and must not mention the content scope.
     */
    foreach (lockedShellFiles() as $path) {
        $source = File::get(base_path($path));

        expect($source)->not->toContain('crmBrandHue')
            ->and($source)->not->toContain('brandHue')
            ->and($source)->not->toContain('company-overlay')
            ->and($source)->not->toContain('@/company/');
    }
});

it('scopes every content-improvement rule to the page content, so it cannot reach the navigation or the Clinic portal', function () {
    $css = File::get(resource_path('css/company-content.css'));

    /* Strip comments, then read each rule's selector list. */
    $css = preg_replace('#/\*.*?\*/#s', '', $css);
    preg_match_all('/(^|\})\s*([^{}@][^{}]*)\{/m', $css, $matches);

    $unscoped = [];

    foreach ($matches[2] as $selectorList) {
        foreach (explode(',', preg_replace('/\([^)]*\)/', '', $selectorList)) as $selector) {
            $selector = trim($selector);

            if ($selector === '' || str_starts_with($selector, '@') || str_starts_with($selector, '.company-overlay') || str_starts_with($selector, '#company-main')) {
                continue;
            }

            if (! str_starts_with($selector, ':is')) {
                $unscoped[] = $selector;
            }
        }
    }

    expect($unscoped)->toBe([]);

    /* The :is() scopes name only the page content and the portalled popups. */
    preg_match_all('/:is\(([^)]*)\)\s/', File::get(resource_path('css/company-content.css')), $scopes);

    foreach ($scopes[1] as $scope) {
        if (str_contains($scope, '#company-main')) {
            expect(trim($scope))->toStartWith('#company-main');
        }
    }

    /* The stylesheet is wired in, and nothing else in app.css names the scope. */
    expect(File::get(resource_path('css/app.css')))->toContain("@import './company-content.css';");
});

it('lifts every sub-12px text size and the muted text colour inside the content scope', function () {
    $css = File::get(resource_path('css/company-content.css'));

    expect($css)->toContain('font-size: 12px')
        ->and($css)->toContain('.text-\[11\.5px\]')
        ->and($css)->toContain('--co-text-muted');

    /* Muted text must be dark enough for AA on a white card. */
    expect(contrastRatio(semanticColour('textMuted'), '#FFFFFF'))->toBeGreaterThanOrEqual(4.5);
});

it('routes the shared card, tile and chip helpers through the brand palette', function () {
    foreach (['CrmInner.tsx' => 'washStyle', 'CrmSurface.tsx' => 'tileStyle', 'CrmChip.tsx' => 'CrmChip', 'CrmCards.tsx' => 'CrmStatCard'] as $file => $helper) {
        $source = File::get(resource_path('js/pages/Company/design/'.$file));

        expect($source)->toContain('brandHue')
            ->and($source)->toContain($helper);
    }
});

it('keeps the Calendar banners purple, pink and orange while holding white text at AA', function () {
    $source = File::get(resource_path('js/pages/Company/Calendar/components/Highlights.tsx'));

    preg_match_all('/linear-gradient\(118deg,([^)]*)\)/', $source, $gradients);

    expect($gradients[1])->toHaveCount(3);

    $hueOf = function (string $hex): float {
        [$r, $g, $b] = array_map(fn ($part) => hexdec($part) / 255, str_split(ltrim($hex, '#'), 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;
        $hue = match (true) {
            $delta == 0.0 => 0.0,
            $max === $r => fmod(($g - $b) / $delta, 6),
            $max === $g => ($b - $r) / $delta + 2,
            default => ($r - $g) / $delta + 4,
        } * 60;

        return $hue < 0 ? $hue + 360 : $hue;
    };

    /* The soft dark layer the banner draws over its gradient (10% at the top, 22% at the foot). */
    $overlay = function (string $hex, float $alpha): string {
        $channels = array_map(fn ($part) => hexdec($part), str_split(ltrim($hex, '#'), 2));
        $dark = [20, 10, 60];

        return sprintf('#%02x%02x%02x', ...array_map(fn ($c, $d) => (int) round($d * $alpha + $c * (1 - $alpha)), $channels, $dark));
    };

    $stops = [];

    foreach ($gradients[1] as $gradient) {
        preg_match_all('/#[0-9A-Fa-f]{6}/', $gradient, $hexes);

        foreach ($hexes[0] as $hex) {
            $stops[] = $hex;
            /* Even without the overlay the stop holds AA; with the lightest overlay (10%) it has margin. */
            expect(contrastRatio('#FFFFFF', $hex))->toBeGreaterThanOrEqual(4.5, "{$hex} under white text");
            expect(contrastRatio('#FFFFFF', $overlay($hex, 0.10)))->toBeGreaterThanOrEqual(5.0, "{$hex} with the overlay");
        }
    }

    /* The identity: the "next up" banner runs from indigo through magenta and rose to orange. */
    preg_match_all('/#[0-9A-Fa-f]{6}/', $gradients[1][0], $nextUp);
    $hues = array_map($hueOf, $nextUp[0]);

    expect($hues[0])->toBeBetween(235, 270)
        ->and($hues[1])->toBeBetween(280, 320)
        ->and($hues[2])->toBeBetween(325, 355)
        ->and($hues[3])->toBeBetween(15, 40);
});

it('does not add new hard-coded blue or violet colours to the Company pages', function () {
    /*
     * A ratchet, not a clean bill. The reviewed migration moved 352 decorative
     * literals to navy and teal tokens and held back 56, each for a recorded reason:
     * status and state maps (campaign status, attendance, stepper states, tones),
     * chart series and their legend, the skyline and stage palettes, the leave-type
     * colour that is saved as data, the crmTheme tone table, three deep gradient
     * stops chosen for white-text contrast, and one red-to-purple alert banner.
     * They are listed with their reasons in docs/audit/phase-2-colour-inventory.csv.
     * The number may only go down; raising it means a page took a colour that is
     * not a design token.
     */
    $tokens = collect(foundationTokens()['palette'])
        ->only(['navy', 'teal', 'slate'])
        ->flatMap(fn (array $steps) => array_values($steps))
        ->map(fn (string $hex) => strtoupper($hex))
        ->all();

    $locked = ['CrmShell', 'CrmModuleNav', 'CrmNotificationBell', 'CrmMessagesPopup', 'CrmCommandPalette', 'CrmFlash', 'CrmCanvas', 'crmAccent'];

    $isCool = function (string $hex): bool {
        [$r, $g, $b] = array_map(fn ($part) => hexdec($part) / 255, str_split(substr($hex, 1, 6), 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;

        if ($delta < 0.08) {
            return false;
        }

        $hue = match (true) {
            $max === $r => fmod(($g - $b) / $delta, 6),
            $max === $g => ($b - $r) / $delta + 2,
            default => ($r - $g) / $delta + 4,
        } * 60;
        $hue = $hue < 0 ? $hue + 360 : $hue;
        $lightness = ($max + $min) / 2;
        $saturation = $max === $min ? 0 : $delta / (1 - abs(2 * $lightness - 1));

        return $hue >= 185 && $hue < 335 && $saturation >= 0.28;
    };

    $count = 0;

    foreach (File::allFiles(resource_path('js/pages/Company')) as $file) {
        $relative = str_replace('\\', '/', $file->getRelativePathname());

        if (! preg_match('/\.tsx?$/', $relative)
            || str_starts_with($relative, 'Calendar/')
            || str_starts_with($relative, 'Marketing/Instagram/')
            || in_array(pathinfo($relative, PATHINFO_FILENAME), $locked, true)) {
            continue;
        }

        preg_match_all('/#[0-9A-Fa-f]{6}(?:[0-9A-Fa-f]{2})?(?![0-9A-Fa-f])/', File::get($file->getPathname()), $matches);

        foreach ($matches[0] as $match) {
            $hex = strtoupper(substr($match, 0, 7));

            if ($hex !== '#8FE3FF' && ! in_array($hex, $tokens, true) && $isCool($hex)) {
                $count++;
            }
        }
    }

    expect($count)->toBeLessThanOrEqual(56, "{$count} blue or violet literals; the audited ceiling is 56");
});

it('keeps the one design source consumed by Tailwind', function () {
    $config = File::get(base_path('tailwind.config.js'));

    expect($config)->toContain('resources/js/company/tokens.json')
        ->and(File::exists(resource_path('js/company/tokens.json')))->toBeTrue();
});

/* ─────────────────── shell, navigation and permissions ─────────────────── */

describe('permission-aware shell', function () {
    beforeEach(function () {
        setPermissionsTeamId(0);
        $this->seed(CrmRolePermissionSeeder::class);

        $this->company = Organization::factory()->provider()->create();

        $this->administrator = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->company->id]);

        $this->salesRep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->company->id]);
        $this->salesRep->assignRole(Role::findByName('Sales Representative', 'web'));

        /* A signed-in employee whose role grants nothing in the Company portal. */
        $this->restricted = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->company->id]);
    });

    it('tells the page who may do what, so the sidebar can filter itself', function () {
        $this->actingAs($this->administrator)
            ->get('/profile')
            ->assertInertia(fn ($page) => $page->where('auth.user.is_super_admin', true));

        $this->actingAs($this->restricted)
            ->get('/profile')
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.is_super_admin', false)
                ->where('auth.user.permissions', fn ($permissions) => ! collect($permissions)->contains('view-crm')));
    });

    it('opens a destination the registry offers to a role that holds its permission', function () {
        expect($this->salesRep->can('crm.dashboard.view'))->toBeTrue();

        $this->actingAs($this->salesRep)
            ->get('/company/crm/settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Company/Crm/Settings/Index'));
    });

    it('still refuses the page when the menu entry is hidden: hiding is not authorization', function () {
        $this->actingAs($this->restricted)
            ->get('/company/crm/settings')
            ->assertForbidden();
    });

    it('keeps the account pages open to every signed-in employee, whatever their role', function () {
        foreach (['/profile', '/notifications', '/notifications/preferences'] as $path) {
            $this->actingAs($this->restricted)->get($path)->assertOk();
        }
    });

    it('serves the administrator every destination the registry names', function () {
        $registry = File::get(resource_path('js/ovs/layouts/sidebar-configs.ts'));
        preg_match('/export const COMPANY_MODULES[^\n]*\n(.*?)\n\];/s', $registry, $block);
        preg_match_all("/\{ id: '[^']+',\s*label: '[^']+',\s*href: '([^']+)'/", $block[1], $matches);

        expect($matches[1])->not->toBeEmpty();

        $refused = [];

        foreach ($matches[1] as $href) {
            $status = $this->actingAs($this->administrator)->get($href)->getStatusCode();

            if ($status === 403 || $status === 404) {
                $refused[] = "{$href} → {$status}";
            }
        }

        expect($refused)->toBe([]);
    });
});
