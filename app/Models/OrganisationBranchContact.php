<?php

namespace App\Models;

use App\Traits\LogModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use NunoMazer\Samehouse\BelongsToTenants;
use Spatie\Activitylog\LogOptions;
use Spatie\Tags\HasTags;

class OrganisationBranchContact extends ApiModel
{
    use HasFactory;
    use HasTags;
    use BelongsToTenants;
    use LogModelActivity;

    protected $table = 'organisation_branch_contacts';

    protected $fillable = [
        'organisation_id',
        'organisation_branch_id',
        'member_id',
        'is_primary',
        'name',
        'phone',
        'email',
        'role',
    ];

    public function organisation(): BelongsTo {
        return $this->belongsTo(Organisation::class);
    }

    public function branch(): BelongsTo {
        return $this->belongsTo(OrganisationBranch::class, 'organisation_branch_id');
    }

    public function profile(): BelongsTo {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /**
     * Format user activities description for organisation branch contacts
     * @override
     */
    public function getActivitylogOptions(): LogOptions
    {
        $orgName = $this->organisation->name;
        $branchName = $this->branch->name;
        $contactName = $this->name;
        $isPrimary = $this->is_primary ? ' primary ' : ' ';

        return LogOptions::defaults()
            ->logAll()
            ->useLogName("organisation_branches")
            ->setDescriptionForEvent(function (string $eventName) use ($orgName, $branchName, $contactName, $isPrimary) {
                if ($eventName == 'created') {
                    return __("Added{$isPrimary}contact \":contact\" to branch \":branch\" in \":org_name\"", [
                        'contact' => $contactName,
                        'branch' => $branchName,
                        'org_name' => $orgName,
                    ]);
                }

                if ($eventName == 'updated') {
                    return __("Updated{$isPrimary}contact \":contact\" in branch \":branch\" in \":org_name\"", [
                        'contact' => $contactName,
                        'branch' => $branchName,
                        'org_name' => $orgName,
                    ]);
                }

                if ($eventName == 'deleted') {
                    return __("Removed{$isPrimary}contact \":contact\" from branch \":branch\" in \":org_name\"", [
                        'contact' => $contactName,
                        'branch' => $branchName,
                        'org_name' => $orgName,
                    ]);
                }
            });
    }
}
