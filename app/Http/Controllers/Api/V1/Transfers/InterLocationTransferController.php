<?php

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Domain\Accounting\Exceptions\PostingException;
use App\Domain\Transfers\AcceptInterLocationTransfer;
use App\Domain\Transfers\InitiateInterLocationTransfer;
use App\Domain\Transfers\InterLocationTransferData;
use App\Domain\Transfers\RejectInterLocationTransfer;
use App\Domain\Transfers\TransferException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Transfers\AcceptTransferRequest;
use App\Http\Requests\Api\V1\Transfers\InitiateTransferRequest;
use App\Http\Resources\V1\InterLocationTransferResource;
use App\Models\Entity;
use App\Models\InterLocationTransfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class InterLocationTransferController extends Controller
{
    public function __construct(
        private InitiateInterLocationTransfer $initiate,
        private AcceptInterLocationTransfer $accept,
        private RejectInterLocationTransfer $reject,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $transfers = InterLocationTransfer::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(25);

        return InterLocationTransferResource::collection($transfers);
    }

    public function show(InterLocationTransfer $interLocationTransfer): InterLocationTransferResource
    {
        return new InterLocationTransferResource($interLocationTransfer);
    }

    public function store(InitiateTransferRequest $request): JsonResponse
    {
        $data = $request->validated();

        $transfer = $this->guard(fn () => $this->initiate->handle(new InterLocationTransferData(
            source: Entity::findOrFail($data['source_entity_id']),
            destination: Entity::findOrFail($data['destination_entity_id']),
            amount: (string) $data['amount'],
            date: $data['date'],
            sourceCashAccountId: $data['source_cash_account_id'],
            sourceDueFromAccountId: $data['source_due_from_account_id'],
            description: $data['description'] ?? null,
            userId: $request->user()->id,
        )));

        return (new InterLocationTransferResource($transfer))->response()->setStatusCode(201);
    }

    public function accept(AcceptTransferRequest $request, InterLocationTransfer $interLocationTransfer): InterLocationTransferResource
    {
        $data = $request->validated();

        $transfer = $this->guard(fn () => $this->accept->handle(
            $interLocationTransfer,
            $data['destination_cash_account_id'],
            $data['destination_due_to_account_id'],
            $request->user(),
        ));

        return new InterLocationTransferResource($transfer);
    }

    public function reject(Request $request, InterLocationTransfer $interLocationTransfer): InterLocationTransferResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);

        $transfer = $this->guard(fn () => $this->reject->handle(
            $interLocationTransfer,
            $request->user(),
            $data['reason'] ?? null,
        ));

        return new InterLocationTransferResource($transfer);
    }

    /**
     * Surface domain rule violations as 422 validation errors.
     *
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function guard(callable $action)
    {
        try {
            return $action();
        } catch (TransferException|PostingException $e) {
            throw ValidationException::withMessages(['transfer' => [$e->getMessage()]]);
        }
    }
}
