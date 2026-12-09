<?php

namespace App\Http\Controllers;

use App\Models\MemberCategorySetting;
use LaravelApiBase\Http\Controllers\ApiController;

/**
 * @group Member Category Settings
 */
class MemberCategorySettingController extends ApiController
{
    public function __construct(MemberCategorySetting $memberCategorySetting) {
        parent::__construct($memberCategorySetting, '');
    }
}
