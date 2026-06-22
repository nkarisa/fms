<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Exceptions\PostingException;
use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\CostCenter;
use App\Models\Journal;
use Illuminate\Support\Facades\DB;

/**
 * The ONE path that writes journals + journal_lines (see CLAUDE.md).
 *
 * - draft(): validate + persist a balanced entry in `draft` (not yet reportable)
 * - post():  transition an approved draft to `posted` (immutable) + audit
 * - handle(): draft then post in one step, for system/auto journals that do not
 *            require approval (e.g. seeded data, internal tooling)
 *
 * Approval-gated records call draft() then, on approval, post().
 */
class PostJournal
{
    public function handle(PostJournalData $data): Journal
    {
        return $this->post($this->draft($data), $data->userId);
    }

    public function draft(PostJournalData $data): Journal
    {
        $currency = $data->currencyCode
            ?? $data->entity->transacting_currency_code
            ?? $data->entity->organisation->base_currency_code;

        $this->assertLinesValid($data->lines);
        $this->assertBalanced($data->lines);
        $this->assertCostCentersBelongToEntity($data);
        $period = $this->resolveOpenPeriod($data->entity->id, $data->journalDate);

        return DB::transaction(function () use ($data, $currency, $period) {
            $journal = Journal::create([
                'entity_id' => $data->entity->id,
                'accounting_period_id' => $period->id,
                'reference' => $data->reference,
                'type' => $data->type,
                'description' => $data->description,
                'journal_date' => $data->journalDate,
                'currency_code' => $currency,
                'status' => Journal::STATUS_DRAFT,
                'created_by' => $data->userId,
            ]);

            foreach ($data->lines as $line) {
                $journal->lines()->create([
                    'account_id' => $line->accountId,
                    'fund_id' => $line->fundId,
                    'cost_center_id' => $line->costCenterId,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                    'rate_to_base' => $line->rateToBase,
                    'description' => $line->description,
                    'is_intercompany' => $line->isIntercompany,
                    'counterparty_entity_id' => $line->counterpartyEntityId,
                ]);
            }

            return $journal->load('lines');
        });
    }

    public function post(Journal $journal, ?int $userId = null): Journal
    {
        if ($journal->status !== Journal::STATUS_DRAFT) {
            throw new PostingException('Only a draft journal can be posted.');
        }

        $period = $journal->period;
        if (! $period || ! $period->isOpen()) {
            throw new PostingException('The accounting period is closed.');
        }

        return DB::transaction(function () use ($journal, $userId) {
            $journal->update([
                'status' => Journal::STATUS_POSTED,
                'posted_at' => now(),
                'posted_by' => $userId,
            ]);

            AuditLog::record('journal.posted', $journal, $userId, $journal->entity_id, [
                'reference' => $journal->reference,
                'currency' => $journal->currency_code,
                'lines' => $journal->lines()->count(),
            ]);

            return $journal;
        });
    }

    /**
     * @param  JournalLineInput[]  $lines
     */
    private function assertLinesValid(array $lines): void
    {
        if (count($lines) < 2) {
            throw new PostingException('A journal needs at least two lines.');
        }

        foreach ($lines as $line) {
            $debit = $this->positive($line->debit);
            $credit = $this->positive($line->credit);

            if ($debit && $credit) {
                throw new PostingException('A line cannot be both a debit and a credit.');
            }
            if (! $debit && ! $credit) {
                throw new PostingException('A line must have a debit or a credit amount.');
            }
            if (bccomp($line->debit, '0', 2) < 0 || bccomp($line->credit, '0', 2) < 0) {
                throw new PostingException('Line amounts cannot be negative.');
            }
        }
    }

    /**
     * Any tagged cost center must belong to the journal's own entity (no
     * cross-entity attribution).
     */
    private function assertCostCentersBelongToEntity(PostJournalData $data): void
    {
        $ids = array_values(array_filter(array_map(
            fn (JournalLineInput $l) => $l->costCenterId,
            $data->lines,
        )));

        if ($ids === []) {
            return;
        }

        $valid = CostCenter::query()
            ->whereIn('id', $ids)
            ->where('entity_id', $data->entity->id)
            ->pluck('id')
            ->all();

        if (array_diff(array_unique($ids), $valid) !== []) {
            throw new PostingException('A cost center does not belong to this entity.');
        }
    }

    /**
     * @param  JournalLineInput[]  $lines
     */
    private function assertBalanced(array $lines): void
    {
        $debit = '0';
        $credit = '0';
        foreach ($lines as $line) {
            $debit = bcadd($debit, $line->debit, 2);
            $credit = bcadd($credit, $line->credit, 2);
        }

        if (bccomp($debit, $credit, 2) !== 0) {
            throw new PostingException("Journal is unbalanced: debits {$debit} != credits {$credit}.");
        }
    }

    private function resolveOpenPeriod(int $entityId, string $date): AccountingPeriod
    {
        $period = AccountingPeriod::query()
            ->whereHas('fiscalYear', fn ($q) => $q->where('entity_id', $entityId))
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->first();

        if (! $period) {
            throw new PostingException("No accounting period covers {$date} for this entity.");
        }

        if (! $period->isOpen()) {
            throw new PostingException("The accounting period for {$date} is closed.");
        }

        return $period;
    }

    private function positive(string $amount): bool
    {
        return bccomp($amount, '0', 2) > 0;
    }
}
