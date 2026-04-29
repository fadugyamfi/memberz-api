<?php

namespace App\Http\Controllers;

use App\Models\OrganisationMemberCategory;
use Illuminate\Http\Request;
use LaravelApiBase\Http\Controllers\ApiControllerBehavior;
use App\Http\Resources\OrganisationMemberCategoryResource;
use App\Models\OrganisationMemberCategorySetting;

/**
 * @group Organisation Member Categories
 * @var Model OrganisationMemberCategory
 */
class OrganisationMemberCategoryController extends Controller
{
    use ApiControllerBehavior {
        store as apiStore;
        update as apiUpdate;
    }

    public function __construct(OrganisationMemberCategory $organisationMemberCategory) {
        $this->setApiModel($organisationMemberCategory);
        $this->setApiResource(OrganisationMemberCategoryResource::class);
    }

    /**
     * Create Group
     */
    public function store(Request $request)
    {
        return $this->apiStore($request);
    }

    /**
     * Update Group
     */
    public function update(Request $request, $id)
    {
        $response = $this->apiUpdate($request, $id);

        $category = OrganisationMemberCategory::find($id);

        if( $request->has('settings') && is_array($request->settings)) {
            // save organisation member category settings
            foreach($request->settings as $setting) {
                if( isset($setting['id']) ) {
                    $model = OrganisationMemberCategorySetting::find($setting['id']);
                    $model->update($setting);
                } else {
                    $category->settings()->create($setting);
                }
            }
        }

        return $response;
    }
}
