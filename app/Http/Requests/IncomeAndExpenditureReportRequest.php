<?php

namespace App\Http\Requests;

use LaravelApiBase\Http\Requests\ApiRequest;

class IncomeAndExpenditureReportRequest extends ApiRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'currency_id' => 'required|integer',
            'group_by' => 'nullable|in:year,month',
            'year' => 'nullable|integer',
            'years' => 'nullable',
            'month' => 'nullable|integer|between:1,12',
        ];
    }
}
