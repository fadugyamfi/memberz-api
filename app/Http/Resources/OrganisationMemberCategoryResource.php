<?php

namespace App\Http\Resources;

use LaravelApiBase\Http\Resources\ApiResource;

class OrganisationMemberCategoryResource extends ApiResource {

    public function toArray($request)
    {
        $data = array_merge(parent::toArray($request), [
            'settings' => OrganisationMemberCategorySettingResource::collection($this->settings),
        ]);

        return $data;
    }
}
