<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

/** Shared helpers for the platform-admin controllers: same paged shape as ApiController, and the audit entry. */
abstract class AdminController extends Controller
{
    protected function paged(Request $request, Builder $query)
    {
        return JsonResource::collection($query->paginate(min((int) $request->input('limit', 15), 100)));
    }

    /** Support actions are logged without organisation_id so they stay out of the org's own feed. */
    protected function audit(Model $model, string $event, string $summary, array $input = []): void
    {
        activity()->inLog('system_admin')
            ->causedBy(Auth::user())
            ->performedOn($model)
            ->event($event)
            ->withProperties(['changes' => $model->getChanges(), 'input' => $input])
            ->log($summary);
    }
}
