<?php

namespace App\Http\Requests;

use LaravelApiBase\Http\Requests\ApiRequest;

/**
 * @bodyParam password string required The new password for the account
 */
class ChangeAccountPasswordRequest extends ApiRequest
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
     * @return array
     */
    public function rules()
    {
        return [
            'organisation_account_id' => 'required|numeric|exists:organisation_accounts,id',
            'password' => 'required|string|min:8|confirmed',
        ];
    }
}
