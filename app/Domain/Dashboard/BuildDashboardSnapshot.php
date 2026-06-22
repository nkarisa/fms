<?php

namespace App\Domain\Dashboard;

use App\Domain\CostCenters\CostCenterFinancials;
use App\Domain\Reporting\LedgerBalances;
use App\Domain\Reporting\ReportPeriod;
use App\Models\Account;
use App\Models\ApprovalRequest;
use App\Models\Asset;
use App\Models\CostCenter;
use App\Models\Currency;
use App\Models\DashboardSnapshot;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\InterLocationTransfer;
use App\Models\StatutoryComponent;
use Illuminate\Support\Collection;

/**
 * Computes the organisation-health metrics for an entity (in its transacting
 * currency) from approved records, and upserts the read-optimised snapshot the
 * dashboard API serves (§3.8).
 */
class BuildDashboardSnapshot
{
    public function __construct(
        private LedgerBalances $ledger,
        private CostCenterFinancials $costCenters,
    ) {}

    public function forEntity(Entity $entity, ?string $asOf = null): DashboardSnapshot
    {
        $asOf ??= now()->toDateString();
        $currency = $entity->transacting_currency_code ?? $entity->organisation->base_currency_code ?? Currency::BASE;

        $position = $this->ledger->perAccount([$entity->id], ReportPeriod::asOf($asOf));
        $ytd = $this->ledger->perAccount([$entity->id], ReportPeriod::between($this->yearStart($asOf), $asOf));

        $revenue = $this->sumType($ytd, Account::TYPE_REVENUE);
        $expense = $this->sumType($ytd, Account::TYPE_EXPENSE);
        $accumulatedSurplus = bcsub($this->sumType($position, Account::TYPE_REVENUE), $this->sumType($position, Account::TYPE_EXPENSE), 2);

        $metrics = [
            'revenue_ytd' => $revenue,
            'expense_ytd' => $expense,
            'surplus_ytd' => bcsub($revenue, $expense, 2),
            'total_assets' => $this->sumType($position, Account::TYPE_ASSET),
            'total_liabilities' => $this->sumType($position, Account::TYPE_LIABILITY),
            'net_assets' => bcadd($this->sumType($position, Account::TYPE_NET_ASSETS), $accumulatedSurplus, 2),
            'statutory_payables_outstanding' => $this->statutoryPayables($position),
            'assets_net_book_value' => $this->assetsNbv($entity),
            'approval_backlog' => ApprovalRequest::where('entity_id', $entity->id)->where('status', ApprovalRequest::STATUS_PENDING)->count(),
            'pending_transfer_acceptances' => InterLocationTransfer::where('destination_entity_id', $entity->id)
                ->where('status', InterLocationTransfer::STATUS_PENDING_ACCEPTANCE)->count(),
            'over_budget_cost_centers' => $this->overBudgetCount($entity, $asOf),
        ];

        return DashboardSnapshot::updateOrCreate(
            ['entity_id' => $entity->id, 'scope' => DashboardSnapshot::SCOPE_ENTITY],
            ['currency_code' => $currency, 'as_of' => $asOf, 'metrics' => $metrics, 'generated_at' => now()],
        );
    }

    private function sumType(Collection $balances, string $type): string
    {
        $total = '0.00';
        foreach ($balances->where('type', $type) as $b) {
            $total = bcadd($total, $b->balance, 2);
        }

        return $total;
    }

    private function statutoryPayables(Collection $position): string
    {
        $ids = StatutoryComponent::whereNotNull('liability_account_id')->pluck('liability_account_id')->unique()->all();

        $total = '0.00';
        foreach ($position->whereIn('account_id', $ids) as $b) {
            $total = bcadd($total, $b->balance, 2);
        }

        return $total;
    }

    private function assetsNbv(Entity $entity): string
    {
        $total = '0.00';
        Asset::where('entity_id', $entity->id)->where('status', Asset::STATUS_ACTIVE)
            ->get(['cost', 'accumulated_depreciation'])
            ->each(function (Asset $a) use (&$total) {
                $total = bcadd($total, $a->netBookValue(), 2);
            });

        return $total;
    }

    private function overBudgetCount(Entity $entity, string $asOf): int
    {
        $fy = FiscalYear::where('entity_id', $entity->id)
            ->whereDate('start_date', '<=', $asOf)->whereDate('end_date', '>=', $asOf)->first();

        if (! $fy) {
            return 0;
        }

        return CostCenter::where('entity_id', $entity->id)->where('status', CostCenter::STATUS_ACTIVE)
            ->get()
            ->filter(fn (CostCenter $cc) => $cc->budgetFor($fy->id) !== null && $this->costCenters->budgetVsActual($cc, $fy)['over_budget'])
            ->count();
    }

    private function yearStart(string $asOf): string
    {
        return substr($asOf, 0, 4).'-01-01';
    }
}
