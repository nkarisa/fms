<?php

namespace App\Domain\Reporting;

use App\Models\Account;
use Illuminate\Support\Collection;

/**
 * IPSAS Statement of Financial Position (balance sheet) as of a date. Net assets
 * include fund balances plus the accumulated surplus/deficit (cumulative revenue
 * less expenses). Assets must equal liabilities + net assets.
 */
class StatementOfFinancialPosition
{
    public function __construct(private LedgerBalances $ledger) {}

    /**
     * @param  int[]  $entityIds
     * @return array{assets: array{lines: array, total: string}, liabilities: array{lines: array, total: string}, net_assets: array{lines: array, accumulated_surplus: string, total: string}, balanced: bool}
     */
    public function for(array $entityIds, string $asOf, bool $inBaseCurrency = false): array
    {
        $balances = $this->ledger->perAccount($entityIds, ReportPeriod::asOf($asOf), $inBaseCurrency);

        $assets = $this->section($balances, Account::TYPE_ASSET);
        $liabilities = $this->section($balances, Account::TYPE_LIABILITY);
        $funds = $this->section($balances, Account::TYPE_NET_ASSETS);

        // Accumulated surplus = cumulative revenue (credit-normal) less expenses.
        $revenue = $this->sumType($balances, Account::TYPE_REVENUE);
        $expense = $this->sumType($balances, Account::TYPE_EXPENSE);
        $accumulatedSurplus = bcsub($revenue, $expense, 2);

        $netAssetsTotal = bcadd($funds['total'], $accumulatedSurplus, 2);

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'net_assets' => [
                'lines' => $funds['lines'],
                'accumulated_surplus' => $accumulatedSurplus,
                'total' => $netAssetsTotal,
            ],
            'balanced' => bccomp(
                $assets['total'],
                bcadd($liabilities['total'], $netAssetsTotal, 2),
                2
            ) === 0,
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

    private function sumType(Collection $balances, string $type): string
    {
        $total = '0.00';
        foreach ($balances->where('type', $type) as $b) {
            $total = bcadd($total, $b->balance, 2);
        }

        return $total;
    }
}
