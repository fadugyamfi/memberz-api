<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatsController extends AdminController
{
    public function index()
    {
        return response()->json(Cache::remember('admin_stats', 300, fn () => $this->compute()));
    }

    private function compute(): array
    {
        $since = now()->subDays(30);
        $orgs = fn () => DB::table('organisations')->where('trashed', 0);

        return [
            'members' => DB::table('members')->where('active', 1)->count(),
            'member_accounts' => DB::table('member_accounts')->where('active', 1)->where('deleted', 0)->count(),
            'organisations' => [
                'active' => $orgs()->where('active', 1)->count(),
                'inactive' => $orgs()->where('active', 0)->count(),
            ],
            'subscriptions_by_plan' => DB::table('organisation_subscriptions as s')
                ->join('organisations as o', 'o.id', '=', 's.organisation_id')
                ->join('subscription_types as t', 't.id', '=', 's.subscription_type_id')
                ->where('s.current', 1)->where('o.active', 1)->where('o.trashed', 0)
                ->groupBy('s.subscription_type_id', 't.name', 't.description', 't.active', 't.capacity')
                ->orderBy('t.active', 'desc')->orderBy('t.capacity')
                ->get(['s.subscription_type_id', 't.name', 't.description', 't.active', DB::raw('count(*) as count')]),
            'sms' => [
                'instant' => DB::table('module_sms_account_instant_messages')->where('sent', 1)->count(),
                'broadcast_pages' => (int) DB::table('module_sms_account_broadcasts')->sum('sent_pages'),
            ],
            'invoices' => [
                'unpaid_count' => $this->unpaid()->count(),
                // never sum across currencies
                'unpaid_by_currency' => $this->unpaid()
                    ->join('currencies as c', 'c.id', '=', 'i.currency_id')
                    ->groupBy('i.currency_id', 'c.currency_code')
                    ->get(['i.currency_id', DB::raw('c.currency_code as code'), DB::raw('sum(i.total_due) as total_due')]),
            ],
            'new_last_30_days' => [
                'organisations' => $orgs()->where('created', '>=', $since)->count(),
                'member_accounts' => DB::table('member_accounts')->where('created', '>=', $since)->count(),
            ],
        ];
    }

    private function unpaid()
    {
        return DB::table('organisation_invoices as i')->where('i.deleted', 0)->where('i.paid', 0)->where('i.total_due', '>', 0);
    }
}
