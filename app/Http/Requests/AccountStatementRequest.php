<?php

namespace App\Http\Requests;

use LaravelApiBase\Http\Requests\ApiRequest;

class AccountStatementRequest extends ApiRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'account_id' => 'required|integer',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ];
    }
}
