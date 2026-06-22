<?php

namespace App\Domain\Transfers;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Forex\ExchangeRateRepository;
use App\Models\ExchangeRate;
use App\Models\InterLocationTransfer;
use Illuminate\Support\Facades\DB;

/**
 * Initiates a transfer: posts the SOURCE leg (Cr Cash, Dr Due-from-destination)
 * and records the transfer as pending acceptance. The destination leg posts only
 * once the receiving location accepts (AcceptInterLocationTransfer).
 */
class InitiateInterLocationTransfer
{
    public function __construct(
        private PostJournal $postJournal,
        private ExchangeRateRepository $rates,
    ) {}

    public function handle(InterLocationTransferData $data): InterLocationTransfer
    {
        if ($data->source->id === $data->destination->id) {
            throw new TransferException('Source and destination must differ.');
        }

        $sourceCurrency = $data->source->transacting_currency_code ?? $data->source->organisation->base_currency_code;
        $destCurrency = $data->destination->transacting_currency_code ?? $data->destination->organisation->base_currency_code;

        $destAmount = $this->rates->convert(
            $data->amount, $sourceCurrency, $destCurrency, ExchangeRate::TYPE_TRANSACTION, $data->date
        );

        return DB::transaction(function () use ($data, $sourceCurrency, $destCurrency, $destAmount) {
            // Source leg: the source parts with cash and is owed by the destination.
            $sourceJournal = $this->postJournal->handle(new PostJournalData(
                entity: $data->source,
                journalDate: $data->date,
                type: 'transfer',
                description: $data->description,
                userId: $data->userId,
                lines: [
                    new JournalLineInput(
                        accountId: $data->sourceDueFromAccountId,
                        debit: $data->amount,
                        isIntercompany: true,
                        counterpartyEntityId: $data->destination->id,
                    ),
                    new JournalLineInput(accountId: $data->sourceCashAccountId, credit: $data->amount),
                ],
            ));

            return InterLocationTransfer::create([
                'source_entity_id' => $data->source->id,
                'destination_entity_id' => $data->destination->id,
                'source_currency_code' => $sourceCurrency,
                'destination_currency_code' => $destCurrency,
                'source_amount' => $data->amount,
                'destination_amount' => $destAmount,
                'description' => $data->description,
                'status' => InterLocationTransfer::STATUS_PENDING_ACCEPTANCE,
                'source_journal_id' => $sourceJournal->id,
                'initiated_by' => $data->userId,
            ]);
        });
    }
}
