<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use NunoMazer\Samehouse\BelongsToTenants;
use Spatie\Tags\HasTags;

class OrganisationBranchContact extends ApiModel
{
    use HasFactory;
    use HasTags;
    use BelongsToTenants;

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
}
