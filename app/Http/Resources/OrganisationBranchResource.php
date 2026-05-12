<?php

namespace App\Http\Resources;

use App\Models\Contribution;
use App\Models\Events\Event;
use App\Models\Member;
use App\Models\OrganisationMember;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganisationBranchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        return array_merge(parent::toArray($request), [
            'organisation' => $this->organisationData(),
            'branch' => $this->branchData(),
            // 'primary_contact' => $this->when($this->primary_member_id, $this->contactData($this->primaryContact), null),
            // 'secondary_contact' => $this->when($this->secondary_member_id, $this->contactData($this->secondaryContact), null),
            'tags' => $this->tags,
            'summary' => $this->summaryData(),
            'contacts' => $this->whenLoaded('contacts', OrganisationBranchContactResource::collection($this->contacts)),
        ]);
    }

    private function organisationData(): array
    {
        return [
            'name' => $this->organisation?->name,
            'email' => $this->organisation?->email,
            'phone' => $this->organisation?->phone,
            'logo' => $this->organisation?->logo,
        ];
    }

    private function branchData(): array
    {
        return [
            'name' => $this->branch?->name,
            'email' => $this->branch?->email,
            'phone' => $this->branch?->phone,
            'logo' => $this->branch?->logo,
            'short_description' => $this->branch?->short_description,
        ];
    }

    private function contactData(?Member $contact): array
    {
        if (!$contact) {
            return [];
        }
        
        return [
            'id' => $contact?->id,
            'title' => $contact?->title,
            'name' => $contact?->full_name,
            'email' => $contact?->email,
            'mobile_number' => $contact?->mobile_number,
            'photo' => [
                'url' => $contact?->profilePhoto?->url,
                'thumbnail' => $contact?->profilePhoto?->thumb_url,
            ],
            
        ];
    }

    private function summaryData(): array
    {
        return [
            'membership_count' => $this->membershipCount(),
            'upcoming_events_count' => $this->upcomingEventsCount(),
            'contributions_ytd' => $this->contributionsYtd(),
        ];
    }

    private function membershipCount(): int
    {
        if (!$this->branch_organisation_id) {
            return 0;
        }

        return OrganisationMember::allTenants()
            ->where('organisation_id', $this->branch_organisation_id)
            ->active()
            ->count();
    }

    private function upcomingEventsCount(): int
    {
        if (!$this->branch_organisation_id) {
            return 0;
        }

        return Event::allTenants()
            ->where('organisation_id', $this->branch_organisation_id)
            ->upcoming()
            ->count();
    }

    private function contributionsYtd(): array
    {
        if (!$this->branch_organisation_id) {
            return [];
        }

        return Contribution::allTenants()
            ->where('organisation_id', $this->branch_organisation_id)
            ->active()
            ->where('year', now()->year)
            ->leftJoin('currencies', 'currencies.id', '=', 'module_member_contributions.currency_id')
            ->selectRaw('currencies.currency_code as currency_code, SUM(module_member_contributions.amount) as total')
            ->groupBy('currencies.currency_code')
            ->orderBy('currencies.currency_code')
            ->get()
            ->map(function ($row) {
                return [
                    'currency_code' => $row->currency_code ?? '',
                    'total' => (float) $row->total,
                ];
            })
            ->values()
            ->all();
    }
}
