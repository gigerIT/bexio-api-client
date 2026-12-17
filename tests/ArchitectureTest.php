<?php
declare(strict_types=1);

test('globals')
    ->expect(['dd', 'ddd', 'die', 'dump', 'ray', 'sleep'])
    ->toBeUsedInNothing();

test('only the provider connects the API package to its debug commands')
    ->expect('Bexio\Debug')
    ->toOnlyBeUsedIn(['Bexio\Debug', 'Bexio\BexioServiceProvider']);
