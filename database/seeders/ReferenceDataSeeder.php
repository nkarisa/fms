<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\Currency;
use Illuminate\Database\Seeder;

/**
 * Base reference data: the USD base currency plus the seeded jurisdictions
 * (Uganda, Kenya) and the United States, with their currencies.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $currencies = [
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'minor_unit' => 2],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'symbol' => 'USh', 'minor_unit' => 0],
            ['code' => 'KES', 'name' => 'Kenyan Shilling', 'symbol' => 'KSh', 'minor_unit' => 2],
        ];

        foreach ($currencies as $c) {
            Currency::updateOrCreate(['code' => $c['code']], $c);
        }

        $countries = [
            ['iso2' => 'US', 'name' => 'United States', 'default_currency_code' => 'USD'],
            ['iso2' => 'UG', 'name' => 'Uganda', 'default_currency_code' => 'UGX'],
            ['iso2' => 'KE', 'name' => 'Kenya', 'default_currency_code' => 'KES'],
        ];

        foreach ($countries as $country) {
            Country::updateOrCreate(['iso2' => $country['iso2']], $country);
        }
    }
}
