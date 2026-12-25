<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/*
 * The rail and the links inside a page offer what the reader can open.
 *
 * The header menu always asked the shared guard for every entry. The floating rail and page content did not, so a
 * Finance Executive was offered Revenue and the deal behind a payment, and Support was offered Renewals, and each
 * opened the 403 page. Both now ask the same guard with the permission the registry declared.
 */

function companyPageSources(): array
{
    $sources = [];

    foreach (File::allFiles(resource_path('js/pages/Company')) as $file) {
        if (preg_match('/\.tsx?$/', $file->getFilename())) {
            $sources[str_replace('\\', '/', $file->getRelativePathname())] = File::get($file->getPathname());
        }
    }

    return $sources;
}

it('draws every module rail through the permission-aware hook', function () {
    $offenders = collect(companyPageSources())
        ->filter(fn (string $source, string $path) => $path !== 'design/useModuleRail.ts' && preg_match('/\bmoduleRail\(/', $source))
        ->keys()
        ->all();

    expect($offenders)->toBe([]);
});

it('filters the rail and page links with the same guard the menu asks, from the same registry', function () {
    $rail = File::get(resource_path('js/pages/Company/design/useModuleRail.ts'));
    $reach = File::get(resource_path('js/pages/Company/design/useCanReach.ts'));

    foreach ([$rail, $reach] as $source) {
        expect($source)->toContain("from '@/hooks/useNavAuthorization'")
            ->toContain('EXECUTIVE_NAV_GROUPS')
            ->toContain('useNavAuthorization()');
    }
});

it('offers the deal behind a payment only to a reader who may open deals', function () {
    $payments = File::get(resource_path('js/pages/Company/Finance/PaymentsWorkspace.tsx'));

    expect($payments)->toContain('useCanReach()')
        ->toContain('const canOpen = canReach(open);')
        ->toContain('canOpen && (');
});

it('leaves the locked shell and the registry untouched', function () {
    $shell = File::get(resource_path('js/pages/Company/design/CrmShell.tsx'));

    expect($shell)->not->toContain('useModuleRail')->not->toContain('useCanReach');
});

it('resolves a brand colour to itself, and everything else as before', function () {
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        $this->markTestSkipped('Node is not installed here.');
    }

    $version = trim((new Process([$node, '--version']))->mustRun()->getOutput());

    if (version_compare(ltrim($version, 'v'), '22.18.0', '<')) {
        $this->markTestSkipped("Node {$version} cannot run TypeScript directly; 22.18 or newer can.");
    }

    $process = new Process([$node, base_path('tests/Feature/Company/Foundation/brand-hue.check.mjs')], base_path());
    $process->run();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toContain('brand hue: ok');
});
