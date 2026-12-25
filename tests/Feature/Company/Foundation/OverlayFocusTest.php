<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/*
 * A dialog hands keyboard focus back to what opened it.
 *
 * Escape closed it, but focus fell to the top of the page when the opener had been removed (a row menu that
 * closed on click, a list that re-rendered), and any render of the page behind an open dialog threw focus out
 * of the field being typed in. The rule now lives in one small module that is run here for real, and the
 * component is held to using it.
 */

it('decides where focus goes after a dialog closes', function () {
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        $this->markTestSkipped('Node is not installed here.');
    }

    $version = trim((new Process([$node, '--version']))->mustRun()->getOutput());

    if (version_compare(ltrim($version, 'v'), '22.18.0', '<')) {
        $this->markTestSkipped("Node {$version} cannot run TypeScript directly; 22.18 or newer can.");
    }

    $process = new Process([$node, base_path('tests/Feature/Company/Foundation/overlay-focus.check.mjs')], base_path());
    $process->run();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toContain('8 groups ok');
});

it('keeps the dialog effect from re-running on every render of the page behind it', function () {
    $source = File::get(base_path('resources/js/pages/Company/design/CrmOverlay.tsx'));

    expect($source)
        ->toContain('const onCloseRef = React.useRef(onClose);')
        ->toContain('onCloseRef.current();')
        ->toContain('panelRef.current?.contains(active)')
        ->toContain('}, [open]);')
        ->not->toContain('}, [open, onClose]);');
});

it('returns focus through the shared rule rather than a bare focus() on the remembered element', function () {
    $source = File::get(base_path('resources/js/pages/Company/design/CrmOverlay.tsx'));

    expect($source)
        ->toContain("from './overlayFocus'")
        ->toContain('focusTargetAfterClose(')
        ->not->toContain('restoreTo.current?.focus');
});
