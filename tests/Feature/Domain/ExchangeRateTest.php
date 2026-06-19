<?php

namespace Tests\Feature\Domain;

use App\Models\Currency;
use App\Models\ExchangeRate;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);
    }

    public function test_a_rate_point_is_unique_per_pair_type_and_date(): void
    {
        ExchangeRate::create([
            'base_currency_code' => 'USD',
            'quote_currency_code' => 'UGX',
            'rate_type' => ExchangeRate::TYPE_CLOSING,
            'rate' => '3750.00000000',
            'effective_date' => '2026-06-30',
            'source' => 'manual',
        ]);

        $this->expectException(QueryException::class);

        // Same pair/type/date again must be rejected — supersede with a new date.
        ExchangeRate::create([
            'base_currency_code' => 'USD',
            'quote_currency_code' => 'UGX',
            'rate_type' => ExchangeRate::TYPE_CLOSING,
            'rate' => '3800.00000000',
            'effective_date' => '2026-06-30',
            'source' => 'manual',
        ]);
    }

    public function test_different_rate_types_can_coexist_for_the_same_date(): void
    {
        foreach ([ExchangeRate::TYPE_CLOSING, ExchangeRate::TYPE_AVERAGE, ExchangeRate::TYPE_TRANSACTION] as $type) {
            ExchangeRate::create([
                'base_currency_code' => 'USD',
                'quote_currency_code' => 'UGX',
                'rate_type' => $type,
                'rate' => '3750.00000000',
                'effective_date' => '2026-06-30',
                'source' => 'manual',
            ]);
        }

        $this->assertSame(3, ExchangeRate::count());
    }
}
