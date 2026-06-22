<?php

namespace App\Http\Requests\Api\V1\Assets;

use App\Models\Asset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssetRequest extends FormRequest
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
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'asset_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'depreciation_expense_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'accumulated_depreciation_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'cost_center_id' => ['nullable', 'integer', 'exists:cost_centers,id'],
            'fund_id' => ['nullable', 'integer', 'exists:funds,id'],
            'acquisition_date' => ['required', 'date'],
            'cost' => ['required', 'numeric', 'gt:0'],
            'residual_value' => ['nullable', 'numeric', 'gte:0'],
            'depreciation_method' => ['required', Rule::in([Asset::METHOD_STRAIGHT_LINE, Asset::METHOD_REDUCING_BALANCE])],
            'useful_life_months' => ['required_if:depreciation_method,'.Asset::METHOD_STRAIGHT_LINE, 'nullable', 'integer', 'min:1'],
            'reducing_balance_rate' => ['required_if:depreciation_method,'.Asset::METHOD_REDUCING_BALANCE, 'nullable', 'numeric', 'gt:0'],
        ];
    }
}
