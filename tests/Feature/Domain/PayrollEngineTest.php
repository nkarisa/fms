<?php

namespace Tests\Feature\Domain;

use App\Domain\Payroll\BuildStatutoryRegime;
use App\Domain\Payroll\PayrollEngine;
use App\Models\Currency;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class PayrollEngineTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $org;

    protected function setUp(): void
    {
        parent::setUp();
        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
            ['code' => 'KES', 'name' => 'Kenyan Shilling', 'minor_unit' => 2, 'is_active' => true],
        ]);
        $this->org = Organisation::factory()->create(['base_currency_code' => 'USD']);
    }

    private function amounts(array $lines): Collection
    {
        return collect($lines)->keyBy('code')->map(fn ($l) => $l['amount']);
    }

    public function test_uganda_paye_and_nssf_golden_values(): void
    {
        $profile = app(BuildStatutoryRegime::class)->uganda($this->org);

        $result = app(PayrollEngine::class)->compute($profile, '1000000');
        $byCode = $this->amounts($result->lines);

        $this->assertSame('50000.00', $byCode['nssf_ee']);    // 5% of 1,000,000
        $this->assertSame('100000.00', $byCode['nssf_er']);   // 10% of 1,000,000
        $this->assertSame('202000.00', $byCode['paye']);      // marginal bands
        $this->assertSame('252000.00', $result->employeeDeductions); // nssf_ee + paye
        $this->assertSame('748000.00', $result->netPay);
    }

    public function test_kenya_paye_uses_gross_minus_nssf_and_personal_relief(): void
    {
        $profile = app(BuildStatutoryRegime::class)->kenya($this->org);

        $result = app(PayrollEngine::class)->compute($profile, '100000');
        $byCode = $this->amounts($result->lines);

        $this->assertSame('2160.00', $byCode['nssf_ee']);     // 6% capped at 36,000
        $this->assertSame('2750.00', $byCode['shif']);        // 2.75%
        $this->assertSame('1500.00', $byCode['housing_ee']);  // 1.5%
        // PAYE on (100,000 − 2,160) = 97,840, less 2,400 relief.
        $this->assertSame('21735.35', $byCode['paye']);
        $this->assertSame('71854.65', $result->netPay);
    }

    public function test_pipeline_base_dependency_is_honoured(): void
    {
        // The Kenya PAYE line records its base as gross − nssf_ee in the trace.
        $profile = app(BuildStatutoryRegime::class)->kenya($this->org);
        $result = app(PayrollEngine::class)->compute($profile, '100000');

        $paye = collect($result->lines)->firstWhere('code', 'paye');
        $this->assertSame('97840.00', $paye['base']);
        $this->assertSame('gross - nssf_ee', $paye['trace']['base_expression']);
        $this->assertArrayHasKey('statutory_profile_id', $paye['trace']); // rate-version trace
    }
}
