<?php

use Bexio\Resources\Other\Countries\Country;
use Bexio\Resources\Other\Countries\Requests\UpdateCountryRequest;

it('reads the country code under its response name and writes it under its request name', function () {
    $country = Country::from(['id' => 1, 'name' => 'Kiribati', 'name_short' => 'KI', 'iso_3166_alpha2' => 'KI']);

    expect($country->iso3166_alpha2)->toBe('KI')
        ->and((new UpdateCountryRequest($country))->body()->all())
        ->toBe(['name' => 'Kiribati', 'name_short' => 'KI', 'iso3166_alpha2' => 'KI']);
});

it('still reads the country code under its request name', function () {
    expect(Country::from(['iso3166_alpha2' => 'KI'])->iso3166_alpha2)->toBe('KI');
});
