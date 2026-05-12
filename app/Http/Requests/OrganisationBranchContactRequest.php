<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use LaravelApiBase\Http\Requests\ApiRequest;

class OrganisationBranchContactRequest extends ApiRequest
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
            'organisation_id' => 'required|numeric|exists:organisations,id',
            'organisation_branch_id' => [
                'required', 'numeric',
                Rule::exists('organisation_branches', 'id'),
            ],
            'member_id' => 'nullable|numeric|exists:members,id',
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'role' => 'nullable|string|max:255',
        ];
    }

    public function messages()
    {
        return [
        ];
    }

    public function bodyParameters()
    {
        return  [
            'organisation_id' => [
                'description' => 'The parent organisation of this relationship',
                'example' => 1
            ],
            'organisation_branch_id' => [
                'description' => 'The branch organisation of this relationship',
                'example' => 2
            ],
            'member_id' => [
                'description' => 'The primary contact person in this organisation',
                'example' => 1234,
                'nullable' => true
            ],
            'name' => [
                'description' => 'The name of the contact person in this organisation',
                'example' => 'John Doe'
            ],
            'phone' => [
                'description' => 'The phone number of the contact person',
                'example' => '+1234567890'
            ],
            'email' => [
                'description' => 'The email address of the contact person',
                'example' => 'john.doe@example.com'
            ],
            'role' => [
                'description' => 'The role of the contact person in the organisation',
                'example' => 'Manager'
            ],
        ];
    }
}
