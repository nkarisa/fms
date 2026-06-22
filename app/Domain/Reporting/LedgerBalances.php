<?php

namespace App\Domain\Reporting;

use App\Models\Journal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Core read model for the financial statements: summed debit/credit per account
 * over a set of entities, from posted (approved) journals only.
 *
 * Amounts are returned in the journals' transaction currency. For consolidation
 * the caller multiplies by each line's rate_to_base (see ConsolidatedLedger).
 */
class LedgerBalances
{
    /**
     * @param  int[]  $entityIds
     * @param  int[]  $eliminateCounterpartyIds  drop intra-group lines whose counterparty is in this scope (consolidation)
     * @return Collection<int, object{account_id:int, code:string, name:string, type:string, normal_balance:string, debit:string, credit:string, balance:string}>
     */
    public function perAccount(array $entityIds, ReportPeriod $period, bool $inBaseCurrency = false, array $eliminateCounterpartyIds = []): Collection
    {
        $debitExpr = $inBaseCurrency
            ? 'SUM(journal_lines.debit * journal_lines.rate_to_base)'
            : 'SUM(journal_lines.debit)';
        $creditExpr = $inBaseCurrency
            ? 'SUM(journal_lines.credit * journal_lines.rate_to_base)'
            : 'SUM(journal_lines.credit)';

        $query = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('journals.entity_id', $entityIds)
            // A reversed journal still hit the ledger; its reversal (also posted)
            // offsets it, so both are included and net to zero.
            ->whereIn('journals.status', [Journal::STATUS_POSTED, Journal::STATUS_REVERSED]);

        // Intra-group elimination: drop inter-company lines whose counterparty is
        // inside the consolidation scope (their reciprocal cancels).
        if ($eliminateCounterpartyIds !== []) {
            $query->where(function ($q) use ($eliminateCounterpartyIds) {
                $q->where('journal_lines.is_intercompany', false)
                    ->orWhereNull('journal_lines.counterparty_entity_id')
                    ->orWhereNotIn('journal_lines.counterparty_entity_id', $eliminateCounterpartyIds);
            });
        }

        $period->applyTo($query);

        return $query
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type', 'accounts.normal_balance')
            ->selectRaw("accounts.id as account_id, accounts.code, accounts.name, accounts.type, accounts.normal_balance, {$debitExpr} as debit, {$creditExpr} as credit")
            ->orderBy('accounts.code')
            ->get()
            ->map(function ($row) {
                $debit = $this->money($row->debit);
                $credit = $this->money($row->credit);

                return (object) [
                    'account_id' => (int) $row->account_id,
                    'code' => $row->code,
                    'name' => $row->name,
                    'type' => $row->type,
                    'normal_balance' => $row->normal_balance,
                    'debit' => $debit,
                    'credit' => $credit,
                    // Signed by the account's normal balance side.
                    'balance' => $row->normal_balance === 'debit'
                        ? bcsub($debit, $credit, 2)
                        : bcsub($credit, $debit, 2),
                ];
            });
    }

    private function money(int|float|string|null $value): string
    {
        return number_format((float) ($value ?? 0), 2, '.', '');
    }
}
