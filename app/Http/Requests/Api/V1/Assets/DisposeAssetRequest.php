<?php

namespace App\Http\Requests\Api\V1\Assets;

use Illuminate\Foundation\Http\FormRequest;

class DisposeAssetRequest extends FormRequest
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
            'disposal_date' => ['required', 'date'],
            'proceeds' => ['required', 'numeric', 'gte:0'],
            'proceeds_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'gain_loss_account_id' => ['required', 'integer', 'exists:accounts,id'],
        ];
    }
}
