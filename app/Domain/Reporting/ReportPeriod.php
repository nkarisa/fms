<?php

namespace App\Domain\Reporting;

use App\Models\FiscalYear;
use Illuminate\Database\Query\Builder;

/**
 * Describes the slice of the ledger a report covers:
 *  - fiscalYear(): flow statements (Financial Performance) — journals posted in
 *    that fiscal year's periods.
 *  - asOf(): position statements (Financial Position) — cumulative up to a date.
 */
class ReportPeriod
{
    private const MODE_FISCAL_YEAR = 'fiscal_year';

    private const MODE_AS_OF = 'as_of';

    private const MODE_BETWEEN = 'between';

    private const MODE_ALL = 'all';

    private function __construct(
        private string $mode,
        private ?int $fiscalYearId = null,
        private ?string $asOfDate = null,
        private ?string $startDate = null,
        private ?string $endDate = null,
    ) {}

    public static function fiscalYear(FiscalYear $fiscalYear): self
    {
        return new self(self::MODE_FISCAL_YEAR, fiscalYearId: $fiscalYear->id);
    }

    public static function asOf(string $date): self
    {
        return new self(self::MODE_AS_OF, asOfDate: $date);
    }

    /** Flow over a date range — used for consolidated performance statements. */
    public static function between(string $start, string $end): self
    {
        return new self(self::MODE_BETWEEN, startDate: $start, endDate: $end);
    }

    public static function all(): self
    {
        return new self(self::MODE_ALL);
    }

    public function applyTo(Builder $query): void
    {
        match ($this->mode) {
            self::MODE_FISCAL_YEAR => $query->whereIn('journals.accounting_period_id', function ($q) {
                $q->select('id')->from('accounting_periods')->where('fiscal_year_id', $this->fiscalYearId);
            }),
            self::MODE_AS_OF => $query->whereDate('journals.journal_date', '<=', $this->asOfDate),
            self::MODE_BETWEEN => $query->whereBetween('journals.journal_date', [$this->startDate, $this->endDate]),
            default => null,
        };
    }
}
