<?php
declare(strict_types=1);

test('globals')
    ->expect(['dd', 'ddd', 'die', 'dump', 'ray', 'sleep'])
    ->toBeUsedInNothing();

test('only the provider connects the API package to its debug commands')
    ->expect('Bexio\Debug')
    ->toOnlyBeUsedIn(['Bexio\Debug', 'Bexio\BexioServiceProvider']);

test('live tests do not turn failed requests into skips', function () {
    $offenders = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/Resources')) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        // Group 1 is the whole catch block, nested blocks included.
        preg_match_all('/catch\s*\([^)]*\)\s*(\{(?:[^{}]++|(?1))*+\})/', file_get_contents($file->getPathname()), $catches);

        if (str_contains(implode($catches[1]), 'markTestSkipped')) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});
