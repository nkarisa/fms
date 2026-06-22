<?php

namespace App\Http\Requests\Api\V1\Transfers;

use Illuminate\Foundation\Http\FormRequest;

class AcceptTransferRequest extends FormRequest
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
            'destination_cash_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'destination_due_to_account_id' => ['required', 'integer', 'exists:accounts,id'],
        ];
    }
}
