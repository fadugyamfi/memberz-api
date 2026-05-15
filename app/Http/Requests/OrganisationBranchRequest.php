<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use LaravelApiBase\Http\Requests\ApiRequest;

class OrganisationBranchRequest extends ApiRequest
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
            'branch_organisation_id' => [
                'nullable', 'numeric',
                Rule::exists('organisations', 'id'),
                Rule::unique('organisation_branches', 'branch_organisation_id')
                    ->where('organisation_id', $this->organisation_id)
                    ->ignore($this->id)
            ],
            'name' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'primary_member_id' => 'nullable|numeric|exists:members,id',
            'secondary_member_id' => 'nullable|numeric|exists:members,id',
            'tags' => ['array', 'nullable'],
            'contacts' => ['array', 'nullable'],
            'contacts.*.member_id' => 'nullable|numeric|exists:members,id',
            'contacts.*.name' => 'required|string|max:255',
            'contacts.*.phone' => 'nullable|string|max:255',
            'contacts.*.email' => 'nullable|email|max:255',
            'contacts.*.role' => 'nullable|string|max:255',
        ];
    }

    public function messages()
    {
        return [
            'branch_organisation_id.unique' => __('Branch already associated with this organisation')
        ];
    }

    public function bodyParameters()
    {
        return  [
            'organisation_id' => [
                'description' => 'The parent organisation of this relationship',
                'example' => 1
            ],
            'branch_organisation_id' => [
                'description' => 'The branch organisation of this relationship',
                'example' => 2
            ],
            'contacts' => [
                'description' => 'The contacts associated with this organisation branch',
                'example' => [
                    [
                        'member_id' => 1234,
                        'name' => 'John Doe',
                        'phone' => '123-456-7890',
                        'email' => 'john.doe@example.com',
                        'role' => 'Primary Contact'
                    ]
                ]
            ]
        ];
    }
}
