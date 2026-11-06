<?php

namespace App\Http\Requests\Expenditure;

use Illuminate\Foundation\Http\FormRequest;
use LaravelApiBase\Http\Requests\ApiFormRequest;

class StoreExpenseRequestRequest extends FormRequest implements ApiFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'organisation_id' => 'required|numeric|exists:organisations,id',
            'currency_id' => 'required|numeric|exists:currencies,id',
            'requested_by_id' => 'nullable|numeric|exists:organisation_members,id',
            'approved_by_id' => 'nullable|numeric|exists:organisation_members,id',
            'voucher_no' => 'nullable|string',
            'request_dt' => 'required|date',
            'amount' => 'required|numeric|min:1',
            'approved_at' => 'nullable|date',
            'requested_by' => 'nullable|string',
            'approved_by' => 'nullable|string',
            'rejected_at' => 'nullable|date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.description' => 'required|string',
            'items.*.currency_id' => 'required|numeric|exists:currencies,id',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.total' => 'required|numeric|min:0',
            'items.*.expense_type_id' => 'nullable|integer',
        ];
    }

    public function bodyParameters()
    {
        return [

        ];
    }
}
