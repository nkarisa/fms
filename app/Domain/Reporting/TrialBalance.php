<?php

namespace App\Domain\Reporting;

/**
 * Trial balance: debit/credit totals per account, and the grand totals which
 * must be equal for a balanced ledger.
 */
class TrialBalance
{
    public function __construct(private LedgerBalances $ledger) {}

    /**
     * @param  int[]  $entityIds
     * @return array{rows: array<int, array<string, string>>, total_debit: string, total_credit: string, balanced: bool}
     */
    public function for(array $entityIds, ?ReportPeriod $period = null, bool $inBaseCurrency = false): array
    {
        $balances = $this->ledger->perAccount($entityIds, $period ?? ReportPeriod::all(), $inBaseCurrency);

        $totalDebit = '0.00';
        $totalCredit = '0.00';
        $rows = [];

        foreach ($balances as $b) {
            $totalDebit = bcadd($totalDebit, $b->debit, 2);
            $totalCredit = bcadd($totalCredit, $b->credit, 2);
            $rows[] = [
                'account_id' => (string) $b->account_id,
                'code' => $b->code,
                'name' => $b->name,
                'type' => $b->type,
                'debit' => $b->debit,
                'credit' => $b->credit,
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'balanced' => bccomp($totalDebit, $totalCredit, 2) === 0,
        ];
    }
}
