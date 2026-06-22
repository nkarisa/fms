<?php

namespace App\Http\Requests\Api\V1\Transfers;

use Illuminate\Foundation\Http\FormRequest;

class InitiateTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_entity_id' => ['required', 'integer', 'exists:entities,id'],
            'destination_entity_id' => ['required', 'integer', 'exists:entities,id', 'different:source_entity_id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'date' => ['required', 'date'],
            'source_cash_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'source_due_from_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
