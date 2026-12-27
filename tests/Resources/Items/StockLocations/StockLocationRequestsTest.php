<?php

namespace Bexio\Resources\Sales\Quotes\Requests;

use Bexio\Resources\Items\StockLocations\StockLocation;
use Bexio\Support\Data\SearchCriteria;

it('can get Stock Locations', function () {
    $locations = StockLocation::useClient(testClient())->all();

    if (count($locations) === 0) {
        \PHPUnit\Framework\Assert::markTestSkipped('No stock locations available');
    }

    expect($locations)->toBeArray()
        ->and($locations[0])->toBeInstanceOf(StockLocation::class)
        ->and($locations[0]->id)->toBeInt();
});

it('can search Stock Locations', function () {
    $locations = StockLocation::useClient(testClient())->all();

    if (count($locations) === 0) {
        \PHPUnit\Framework\Assert::markTestSkipped('No stock locations available');
    }

    $searchable = $locations[0];

    if (!$searchable->name) {
        \PHPUnit\Framework\Assert::markTestSkipped('No searchable stock location available');
    }

    $results = StockLocation::useClient(testClient())
        ->query()
        ->where('name', SearchCriteria::LIKE, $searchable->name)
        ->get();

    expect($results)->toBeArray()
        ->and($results[0])->toBeInstanceOf(StockLocation::class);
});

it('can get first Stock Location using query builder', function () {
    $location = StockLocation::useClient(testClient())->query()->first();

    if (!$location) {
        \PHPUnit\Framework\Assert::markTestSkipped('No stock locations available');
    }

    expect($location)->toBeInstanceOf(StockLocation::class)
        ->and($location->id)->toBeInt();
});



