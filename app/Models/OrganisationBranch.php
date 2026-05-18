<?php

namespace App\Models;

use App\Observers\OrganisationBranchObserver;
use App\Traits\LogModelActivity;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use NunoMazer\Samehouse\BelongsToTenants;
use Spatie\Activitylog\LogOptions;
use Spatie\Tags\HasTags;

#[ObservedBy(OrganisationBranchObserver::class)]
class OrganisationBranch extends ApiModel
{
    use HasFactory;
    use HasTags;
    use BelongsToTenants;
    use LogModelActivity;

    protected $table = 'organisation_branches';

    protected $fillable = [
        'organisation_id',
        'branch_organisation_id',
        'primary_member_id',
        'secondary_member_id',
        'name',
        'location',
    ];

    public function organisation(): BelongsTo {
        return $this->belongsTo(Organisation::class);
    }

    public function branch(): BelongsTo {
        return $this->belongsTo(Organisation::class, 'branch_organisation_id');
    }

    public function primaryContact(): BelongsTo {
        return $this->belongsTo(Member::class, 'primary_member_id');
    }

    public function secondaryContact(): BelongsTo {
        return $this->belongsTo(Member::class, 'secondary_member_id');
    }

    public function contacts() {
        return $this->hasMany(OrganisationBranchContact::class, 'organisation_branch_id');
    }

    /**
     * Format user activities description for organisation branches
     * @override
     */
    public function getActivitylogOptions(): LogOptions
    {
        $orgName = $this->organisation->name;
        $branchName = $this->name;

        return LogOptions::defaults()
            ->logAll()
            ->useLogName("organisation_branches")
            ->setDescriptionForEvent(function (string $eventName) use ($orgName, $branchName) {
                if ($eventName == 'created') {
                    return __("Created branch \":branch\" in \":org_name\"", [
                        'branch' => $branchName,
                        'org_name' => $orgName,
                    ]);
                }

                if ($eventName == 'updated') {
                    return __("Updated branch \":branch\" in \":org_name\"", [
                        'branch' => $branchName,
                        'org_name' => $orgName,
                    ]);
                }

                if ($eventName == 'deleted') {
                    return __("Deleted branch \":branch\" from \":org_name\"", [
                        'branch' => $branchName,
                        'org_name' => $orgName,
                    ]);
                }
            });
    }
}
