<?php

namespace App\Http\Requests;

use App\Models\ContributionReceiptSetting;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use LaravelApiBase\Http\Requests\ApiRequest;

/**
 * Several contributions recorded together under one receipt.
 *
 * @bodyParam organisation_id numeric required Organisation id. Example: 1
 * @bodyParam receipt_dt date required Receipt date. Example: 2020-01-01
 * @bodyParam receipt_no string Receipt no. Required when receipt numbering is manual. Example: 010010
 * @bodyParam counted_by string Who counted the cash received. Required when the organisation setting is on. Example: J. Mensah, A. Owusu
 * @bodyParam send_sms boolean required Send SMS receipts to members. Example: true
 * @bodyParam contributions object[] required The contributions to record. Each takes the same fields as a single contribution.
 */
class ContributionBatchRequest extends ApiRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $settings = ContributionReceiptSetting::first();

        // Per-line rules are the single-contribution rules, minus the receipt-level fields.
        $lineRules = Arr::except((new ContributionRequest())->rules(), [
            'organisation_id', 'module_contribution_receipt_id', 'receipt_no', 'receipt_dt', 'counted_by', 'send_sms', 'active',
        ]);

        return array_merge([
            'organisation_id' => 'required|numeric|exists:organisations,id',
            'receipt_dt' => 'required|date',
            'receipt_no' => [Rule::requiredIf($settings?->receipt_mode == 'manual'), 'nullable', 'string', 'max:50'],
            'counted_by' => [Rule::requiredIf((bool) $settings?->require_counted_by), 'nullable', 'string', 'max:255'],
            'send_sms' => 'required|boolean',
            'contributions' => 'required|array|min:1|max:100',
        ], Arr::prependKeysWith($lineRules, 'contributions.*.'));
    }
}
