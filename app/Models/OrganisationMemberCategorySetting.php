<?php

namespace App\Models;

use App\Traits\SoftDeletesWithActiveFlag;
use App\Traits\HasCakephpTimestamps;
use NunoMazer\Samehouse\BelongsToTenants;

class OrganisationMemberCategorySetting extends ApiModel
{

    use BelongsToTenants, SoftDeletesWithActiveFlag, HasCakephpTimestamps;


    const ACTIVITY_FEED = 8;
    const BIRTHDAY_FEATURES = 9;

    const ENABLED_FLAG_VALUES = ['1', 'true', 'yes', 'on'];

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'organisation_member_category_settings';

    /**
     * Attributes that should be mass-assignable.
     *
     * @var array
     */
    protected $fillable = ['organisation_id', 'organisation_member_category_id', 'member_category_setting_id', 'value', 'created', 'modified', 'active'];

    /**
     * The attributes excluded from the model's JSON form.
     *
     * @var array
     */
    protected $hidden = [];

    /**
     * The attributes that should be casted to native types.
     *
     * @var array
     */
    protected $casts = [];

    /**
     * The attributes that should be mutated to dates.
     *
     * @var array
     */
    protected $dates = ['created', 'modified'];


    public function organisation() {
        return $this->belongsTo(Organisation::class);
    }

    public function category() {
        return $this->belongsTo(OrganisationMemberCategory::class);
    }

    public function settingType() {
        return $this->belongsTo(MemberCategorySetting::class, 'member_category_setting_id');
    }

    public static function enabledFlagValues(): array {
        return self::ENABLED_FLAG_VALUES;
    }
}
