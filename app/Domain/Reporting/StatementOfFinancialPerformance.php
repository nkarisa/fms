<?php

namespace App\Domain\Reporting;

use App\Models\Account;
use Illuminate\Support\Collection;

/**
 * IPSAS Statement of Financial Performance (income & expenditure): revenue less
 * expenses for a fiscal year, yielding the surplus/deficit.
 */
class StatementOfFinancialPerformance
{
    public function __construct(private LedgerBalances $ledger) {}

    /**
     * @param  int[]  $entityIds
     * @return array{revenue: array{lines: array<int, array<string,string>>, total: string}, expenses: array{lines: array<int, array<string,string>>, total: string}, surplus_or_deficit: string}
     */
    public function for(array $entityIds, ReportPeriod $period, bool $inBaseCurrency = false): array
    {
        $balances = $this->ledger->perAccount($entityIds, $period, $inBaseCurrency);

        $revenue = $this->section($balances, Account::TYPE_REVENUE);
        $expenses = $this->section($balances, Account::TYPE_EXPENSE);

        return [
            'revenue' => $revenue,
            'expenses' => $expenses,
            'surplus_or_deficit' => bcsub($revenue['total'], $expenses['total'], 2),
        ];
    }

    /**
     * @return array{lines: array<int, array<string,string>>, total: string}
     */
    private function section(Collection $balances, string $type): array
    {
        $lines = [];
        $total = '0.00';

        foreach ($balances->where('type', $type) as $b) {
            $lines[] = ['code' => $b->code, 'name' => $b->name, 'amount' => $b->balance];
            $total = bcadd($total, $b->balance, 2);
        }

        return ['lines' => $lines, 'total' => $total];
    }
}
