<?php

namespace App\Http\Requests;

use LaravelApiBase\Http\Requests\ApiRequest;

class DuesArrearsRequest extends ApiRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'contribution_type_id' => 'required|integer',
            'year' => 'required|integer',
            'organisation_member_category_id' => 'nullable|integer',
        ];
    }
}
