<?php

namespace App\Domain\Reporting;

use App\Domain\Forex\ExchangeRateRepository;
use App\Models\Account;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\ExchangeRate;
use Illuminate\Support\Collection;

/**
 * Consolidated IPSAS statements for an entity sub-tree (HQ or any node), in the
 * USD presentation currency. Each foreign operation is translated per IPSAS 4:
 * assets/liabilities at the closing rate, revenue/expenses at the average rate,
 * with the net difference recognised in the Foreign Currency Translation
 * Reserve (FCTR) as the balancing figure.
 */
class ConsolidatedStatements
{
    public function __construct(
        private LedgerBalances $ledger,
        private ExchangeRateRepository $rates,
    ) {}

    /**
     * @return array{revenue: string, expenses: string, surplus_or_deficit: string, currency: string}
     */
    public function financialPerformance(Entity $root, string $start, string $end): array
    {
        $revenue = '0.00';
        $expenses = '0.00';
        $scope = $root->subtreeIds();

        foreach ($this->scopeCurrencies($root) as $entityId => $currency) {
            $balances = $this->ledger->perAccount([$entityId], ReportPeriod::between($start, $end), false, $scope);
            $revLocal = $this->sumType($balances, Account::TYPE_REVENUE);
            $expLocal = $this->sumType($balances, Account::TYPE_EXPENSE);

            $revenue = bcadd($revenue, $this->rates->toUsd($revLocal, $currency, ExchangeRate::TYPE_AVERAGE, $end), 2);
            $expenses = bcadd($expenses, $this->rates->toUsd($expLocal, $currency, ExchangeRate::TYPE_AVERAGE, $end), 2);
        }

        return [
            'revenue' => $revenue,
            'expenses' => $expenses,
            'surplus_or_deficit' => bcsub($revenue, $expenses, 2),
            'currency' => Currency::BASE,
        ];
    }

    /**
     * @return array{assets: string, liabilities: string, funds: string, accumulated_surplus: string, translation_reserve: string, net_assets: string, balanced: bool, currency: string}
     */
    public function financialPosition(Entity $root, string $asOf): array
    {
        $assets = $liabilities = $funds = $accumulatedSurplus = '0.00';
        $scope = $root->subtreeIds();

        foreach ($this->scopeCurrencies($root) as $entityId => $currency) {
            $balances = $this->ledger->perAccount([$entityId], ReportPeriod::asOf($asOf), false, $scope);

            // Position items at the closing rate.
            $assets = bcadd($assets, $this->rates->toUsd($this->sumType($balances, Account::TYPE_ASSET), $currency, ExchangeRate::TYPE_CLOSING, $asOf), 2);
            $liabilities = bcadd($liabilities, $this->rates->toUsd($this->sumType($balances, Account::TYPE_LIABILITY), $currency, ExchangeRate::TYPE_CLOSING, $asOf), 2);
            $funds = bcadd($funds, $this->rates->toUsd($this->sumType($balances, Account::TYPE_NET_ASSETS), $currency, ExchangeRate::TYPE_CLOSING, $asOf), 2);

            // Accumulated surplus is a performance figure -> average rate.
            $surplusLocal = bcsub(
                $this->sumType($balances, Account::TYPE_REVENUE),
                $this->sumType($balances, Account::TYPE_EXPENSE),
                2
            );
            $accumulatedSurplus = bcadd($accumulatedSurplus, $this->rates->toUsd($surplusLocal, $currency, ExchangeRate::TYPE_AVERAGE, $asOf), 2);
        }

        // FCTR is the balancing figure: assets = liabilities + funds + surplus + FCTR.
        $translationReserve = bcsub(
            bcsub($assets, $liabilities, 2),
            bcadd($funds, $accumulatedSurplus, 2),
            2
        );
        $netAssets = bcadd(bcadd($funds, $accumulatedSurplus, 2), $translationReserve, 2);

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'funds' => $funds,
            'accumulated_surplus' => $accumulatedSurplus,
            'translation_reserve' => $translationReserve,
            'net_assets' => $netAssets,
            'balanced' => bccomp($assets, bcadd($liabilities, $netAssets, 2), 2) === 0,
            'currency' => Currency::BASE,
        ];
    }

    /**
     * Map of entity id => transacting currency for the consolidation scope.
     *
     * @return array<int, string>
     */
    private function scopeCurrencies(Entity $root): array
    {
        $base = $root->organisation->base_currency_code ?? Currency::BASE;

        return Entity::whereIn('id', $root->subtreeIds())
            ->get()
            ->mapWithKeys(fn (Entity $e) => [$e->id => $e->transacting_currency_code ?? $base])
            ->all();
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
