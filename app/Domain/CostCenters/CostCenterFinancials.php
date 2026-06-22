<?php

namespace App\Domain\CostCenters;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\FiscalYear;
use App\Models\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Budget-vs-actual and project P&L for a cost center, in the entity's
 * transacting currency. Only posted (approved) journals are included.
 */
class CostCenterFinancials
{
    /**
     * Revenue, expense and net attributable to a cost center.
     *
     * @return array{revenue: string, expense: string, net: string}
     */
    public function profitAndLoss(CostCenter $costCenter, ?FiscalYear $fiscalYear = null): array
    {
        $rows = $this->totalsByType($costCenter, $fiscalYear);

        // Revenue is a credit-normal balance; expense is debit-normal.
        $revenue = bcsub($rows[Account::TYPE_REVENUE]['credit'], $rows[Account::TYPE_REVENUE]['debit'], 2);
        $expense = bcsub($rows[Account::TYPE_EXPENSE]['debit'], $rows[Account::TYPE_EXPENSE]['credit'], 2);

        return [
            'revenue' => $revenue,
            'expense' => $expense,
            'net' => bcsub($revenue, $expense, 2),
        ];
    }

    /**
     * @return array{budget: string, actual: string, variance: string, over_budget: bool}
     */
    public function budgetVsActual(CostCenter $costCenter, FiscalYear $fiscalYear): array
    {
        $budget = $costCenter->budgetFor($fiscalYear->id)?->amount ?? '0.00';
        $budget = number_format((float) $budget, 2, '.', '');

        $actual = $this->profitAndLoss($costCenter, $fiscalYear)['expense'];
        $variance = bcsub($budget, $actual, 2);

        return [
            'budget' => $budget,
            'actual' => $actual,
            'variance' => $variance,
            'over_budget' => bccomp($actual, $budget, 2) > 0,
        ];
    }

    /**
     * Summed debit/credit per account type for the cost center.
     *
     * @return array<string, array{debit: string, credit: string}>
     */
    private function totalsByType(CostCenter $costCenter, ?FiscalYear $fiscalYear): array
    {
        $query = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journal_lines.cost_center_id', $costCenter->id)
            ->whereIn('journals.status', [Journal::STATUS_POSTED, Journal::STATUS_REVERSED]);

        if ($fiscalYear) {
            $query->whereIn('journals.accounting_period_id', function ($q) use ($fiscalYear) {
                $q->select('id')->from('accounting_periods')->where('fiscal_year_id', $fiscalYear->id);
            });
        }

        $rows = $query
            ->groupBy('accounts.type')
            ->selectRaw('accounts.type as type, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->get();

        $totals = [];
        foreach ([Account::TYPE_ASSET, Account::TYPE_LIABILITY, Account::TYPE_NET_ASSETS, Account::TYPE_REVENUE, Account::TYPE_EXPENSE] as $type) {
            $totals[$type] = ['debit' => '0.00', 'credit' => '0.00'];
        }

        foreach ($rows as $row) {
            $totals[$row->type] = [
                'debit' => number_format((float) $row->debit, 2, '.', ''),
                'credit' => number_format((float) $row->credit, 2, '.', ''),
            ];
        }

        return $totals;
    }
}
