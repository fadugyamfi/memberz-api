<?php

namespace App\Http\Requests;

use LaravelApiBase\Http\Requests\ApiRequest;

class ExpenseLedgerRequest extends ApiRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'currency_id' => 'required|numeric',
            'expense_type_id' => 'nullable|integer',
            'account_id' => 'nullable|integer',
        ];
    }
}
