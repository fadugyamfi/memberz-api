<?php

use App\Http\Controllers\Accounts\AccountActivationController;
use App\Http\Controllers\Accounts\AccountPasswordChangeController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\ContributionController;
use App\Http\Controllers\ContributionPaymentTypeController;
use App\Http\Controllers\ContributionReceiptController;
use App\Http\Controllers\ContributionReceiptSettingController;
use App\Http\Controllers\ContributionSummaryReportController;
use App\Http\Controllers\ExpenseSummaryReportController;
use App\Http\Controllers\ContributionTypeController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\Events\CalendarController;
use App\Http\Controllers\Events\EventAttendeeController;
use App\Http\Controllers\Events\EventController;
use App\Http\Controllers\Events\EventRegistrationController;
use App\Http\Controllers\Events\EventReminderBroadcastController;
use App\Http\Controllers\Events\EventReminderController;
use App\Http\Controllers\Events\EventSessionController;
use App\Http\Controllers\Expenditure\ExpenseAccountController;
use App\Http\Controllers\Expenditure\ExpenseController;
use App\Http\Controllers\Expenditure\ExpenseRequestController;
use App\Http\Controllers\Expenditure\ExpenseRequestItemController;
use App\Http\Controllers\Expenditure\ExpenseTypeController;
use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\MemberAccountController;
use App\Http\Controllers\MemberCategorySettingController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberImageController;
use App\Http\Controllers\MemberRelationController;
use App\Http\Controllers\MemberRelationTypeController;
use App\Http\Controllers\Membership\AnniversaryController;
use App\Http\Controllers\Membership\BirthdayController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganisationAccountController;
use App\Http\Controllers\OrganisationAnniversaryController;
use App\Http\Controllers\OrganisationBranchContactController;
use App\Http\Controllers\OrganisationBranchController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\OrganisationFileImportController;
use App\Http\Controllers\OrganisationGroupController;
use App\Http\Controllers\OrganisationGroupLeaderController;
use App\Http\Controllers\OrganisationGroupTypeController;
use App\Http\Controllers\OrganisationInvoiceController;
use App\Http\Controllers\OrganisationInvoiceItemController;
use App\Http\Controllers\OrganisationInvoicePaymentController;
use App\Http\Controllers\OrganisationLogoController;
use App\Http\Controllers\OrganisationMemberAnniversaryController;
use App\Http\Controllers\OrganisationMemberCategoryController;
use App\Http\Controllers\OrganisationMemberCategorySettingController;
use App\Http\Controllers\OrganisationMemberController;
use App\Http\Controllers\OrganisationMemberGroupController;
use App\Http\Controllers\OrganisationMemberImportController;
use App\Http\Controllers\OrganisationPaymentPlatformController;
use App\Http\Controllers\OrganisationRegistrationFormController;
use App\Http\Controllers\OrganisationRoleController;
use App\Http\Controllers\OrganisationSettingController;
use App\Http\Controllers\OrganisationSettingTypeController;
use App\Http\Controllers\OrganisationSubscriptionController;
use App\Http\Controllers\OrganisationTypeController;
use App\Http\Controllers\PaymentPlatformController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\Reporting\AccountStatementController;
use App\Http\Controllers\Reporting\ContributorsByTypeController;
use App\Http\Controllers\Reporting\DuesArrearsController;
use App\Http\Controllers\Reporting\ExpenseLedgerController;
use App\Http\Controllers\Reporting\ExpenseRequestsReportController;
use App\Http\Controllers\Reporting\IncomeAndExpenditureReportController;
use App\Http\Controllers\Reporting\IncomeSummaryController;
use App\Http\Controllers\Reporting\MonthlyConsolidatedReportController;
use App\Http\Controllers\Reporting\NonContributingMembersController;
use App\Http\Controllers\Reporting\TopContributorsController;
use App\Http\Controllers\ResetPasswordController;
use App\Http\Controllers\Sms\SummaryController;
use App\Http\Controllers\SmsAccountController;
use App\Http\Controllers\SmsAccountMessageController;
use App\Http\Controllers\SmsAccountTopupController;
use App\Http\Controllers\SmsBroadcastController;
use App\Http\Controllers\SmsBroadcastListController;
use App\Http\Controllers\SmsCreditController;
use App\Http\Controllers\SubscriptionTypeController;
use App\Http\Controllers\Support\SystemSettingController;
use App\Http\Controllers\SystemSettingCategoryController;
use App\Http\Controllers\SystemSettingController as ControllersSystemSettingController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TransactionTypeController;
use App\Http\Controllers\TwoFactorAuthController;
use App\Http\Controllers\VerifyEmailController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
 */

/** Unauthenticated auth routes */
Route::prefix('auth')->group(function () {
    Route::post('forgot-password', ForgotPasswordController::class)->name('auth.forgot-password');
    Route::post('reset-password', ResetPasswordController::class)->name('route.reset-password');
    Route::post('register', RegisterController::class)->name('auth.register');
    Route::post('login', [AuthController::class, 'login'])->name('auth.login');
    Route::get('verify/{token}', VerifyEmailController::class)->name('auth.verify');
    Route::post('2fa-validate', [AuthController::class, 'twoFaValidate'])->name('auth.two-factor-auth');

    /** Authenticated auth routes */
    Route::middleware(['api'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('refresh', [AuthController::class, 'refresh'])->name('auth.refresh')->middleware('not-impersonating');
        Route::get('me', [AuthController::class, 'me'])->name('auth.me');
    });
});

// System management routes. Disabled temporarily
Route::group(['middleware' => ['api'], 'prefix' => 'system'], function () {
    Route::get('/settings', [SystemSettingController::class, 'index']);
    // Route::post('database/migrate', 'Support\SystemController@migrate');
    // Route::post('database/rollback', 'Support\SystemController@rollback');
    // Route::post('database/seed', 'Support\SystemController@seed');
    // Route::post('cache/routes', 'Support\SystemController@cacheRoutes');
    // Route::post('cache/config', 'Support\SystemController@cacheConfig');
    // Route::post('cache/clear', 'Support\SystemController@cacheClear');
});

Route::controller(OrganisationController::class)->group(function() {
    Route::get('organisations/public', 'index');
    Route::get('organisations/slugs', 'slugs');
    Route::get('organisations/recommended', 'recommended');
    Route::get('organisations/list', 'list');
});

/**
 * Public organisation routes for fetching data without an authentication token
 *
 * X-Tenant-Id Header is required
 */
Route::group([
    'prefix' => 'organisations/by-slug/{orgSlug}',
    'middleware' => 'multi-tenant-no-auth',
    'where' => ['orgSlug' => '[A-Za-z0-9][A-Za-z0-9-]*'],
], function () {
    Route::get('/', [OrganisationController::class, 'getBySlug'])->withoutMiddleware('multi-tenant-no-auth');
    Route::get('/organisation_registration_forms/{slug}', [OrganisationRegistrationFormController::class, 'getBySlug']);
    Route::post('/members', [MemberController::class, 'store']);
    Route::post('/member_accounts', [MemberAccountController::class, 'store']);
    Route::post('/organisation_members', [OrganisationMemberController::class, 'store']);
    Route::get('/organisation_members/{id}', [OrganisationMemberController::class, 'registrant']);
    Route::get('/organisation_members', [OrganisationMemberController::class, 'index']);

    Route::post('/memberships', [OrganisationMemberController::class, 'store']);
    Route::delete('/memberships/{id}', [OrganisationMemberController::class, 'destroyMembership']);
    Route::get('/memberships/{id}', [OrganisationMemberController::class, 'registrant']);
    Route::get('/memberships', [OrganisationMemberController::class, 'index']);
    Route::get('/membership_categories', [OrganisationMemberCategoryController::class, 'index']);
});

/**
 * User must be logged into application to access these routes
 */
Route::middleware(['auth:api'])->group(function () {

    Route::get('member_accounts/{id}/organisations', [MemberAccountController::class, 'organisations']);

    Route::get('members/{id}/organisations', [MemberController::class, 'organisations']);
    Route::get('members/{id}/memberships', [MemberController::class, 'memberships']);
    Route::get('members/{id}/upcoming-events', [MemberController::class, 'upcomingEvents']);
    Route::get('members/{id}/past-events', [MemberController::class, 'pastEvents']);

    Route::get('organisation_accounts/{organisation_id}/{member_account_id}', [OrganisationAccountController::class, 'userAccount']);
    Route::post('organisations/{id}/logo', [OrganisationLogoController::class, 'update'])->whereNumber('id');

    Route::post('events/{event}/register', EventRegistrationController::class);
    Route::delete('impersonations', [Admin\ImpersonationController::class, 'destroy']);

    Route::apiResource('banks', BankController::class)->only(['index', 'show']);
    Route::apiResource('countries', CountryController::class)->only(['index', 'show']);
    Route::apiResource('currencies', CurrencyController::class)->only(['index', 'show']);
    Route::apiResource('members', MemberController::class);
    Route::apiResource('member_accounts', MemberAccountController::class)->except(['update', 'destroy']);
    Route::put('member_accounts/{member_account}', [MemberAccountController::class, 'update'])->middleware('not-impersonating');
    Route::delete('member_accounts/{member_account}', [MemberAccountController::class, 'destroy'])->middleware('not-impersonating');
    Route::apiResource('member_images', MemberImageController::class);
    Route::apiResource('member_relation_types', MemberRelationTypeController::class);
    Route::apiResource('member_relations', MemberRelationController::class);
    Route::apiResource('permissions', PermissionController::class)->only(['index', 'show']);
    Route::apiResource('organisations', OrganisationController::class)->whereNumber('organisation');
    Route::apiResource('organisation_types', OrganisationTypeController::class)->only(['index', 'show']);
    Route::apiResource('payment_platforms', PaymentPlatformController::class)->only(['index', 'show']);

    Route::apiResource('subscription_types', SubscriptionTypeController::class)->only(['index', 'show']);
    Route::apiResource('system_settings', ControllersSystemSettingController::class)->only(['index', 'show']);
    Route::apiResource('system_setting_category', SystemSettingCategoryController::class)->only(['index', 'show']);
    Route::apiResource('transaction_types', TransactionTypeController::class)->only(['index', 'show']);

    Route::controller(NotificationController::class)->group(function () {
        Route::post('notifications/{id}/mark_read', 'markRead');
        Route::post('notifications/mark_all_read', 'markAllRead');
        Route::get('notifications/unread', 'unread');
        Route::get('notifications', 'index');
    });

    Route::controller(TwoFactorAuthController::class)->group(function () {
        Route::post('2fa/send-code', 'sendCode')->middleware('not-impersonating');
        Route::post("2fa/enable", 'enable')->middleware('not-impersonating');
        Route::post("2fa/disable", 'disable')->middleware('not-impersonating');
    });
});

/**
 * Reference data: reads are open (above), writes are for system admins only.
 */
Route::middleware(['auth:api', 'system-admin'])->group(function () {
    Route::apiResource('banks', BankController::class)->except(['index', 'show']);
    Route::apiResource('countries', CountryController::class)->except(['index', 'show']);
    Route::apiResource('currencies', CurrencyController::class)->except(['index', 'show']);
    Route::apiResource('permissions', PermissionController::class)->except(['index', 'show']);
    Route::apiResource('organisation_types', OrganisationTypeController::class)->except(['index', 'show']);
    Route::apiResource('payment_platforms', PaymentPlatformController::class)->except(['index', 'show']);
    Route::apiResource('subscription_types', SubscriptionTypeController::class)->except(['index', 'show']);
    Route::apiResource('system_settings', ControllersSystemSettingController::class)->except(['index', 'show']);
    Route::apiResource('system_setting_category', SystemSettingCategoryController::class)->except(['index', 'show']);
    Route::apiResource('transaction_types', TransactionTypeController::class)->except(['index', 'show']);
});

/**
 * User must be logged in to application
 * User must belong to a valid organisation to access the following routes
 */
Route::middleware(['auth:api', 'multi-tenant'])->group(function () {
    Route::controller(ActivityLogController::class)->group(function () {
        Route::get('activity_logs/search', 'search');
        Route::get('activity_logs/log_groups', 'logGroups');
    });

    Route::controller(OrganisationMemberController::class)->group(function () {
        Route::get('organisation_members/statistics', 'statistics');
        Route::get('organisation_members/unapproved', 'unapproved');
    });

    Route::controller(OrganisationRoleController::class)->group(function () {
        Route::get('organisation_roles/{id}/permissions', 'permissions');
        Route::post('organisation_roles/{id}/permissions', 'syncPermissions');
    });

    Route::controller(OrganisationSubscriptionController::class)->group(function () {
        Route::post('organisation_subscriptions/{id}/renew', 'renew');
        Route::post('organisation_subscriptions/{id}/upgrade', 'upgrade');
    });

    Route::controller(BirthdayController::class)->group(function () {
        Route::get('organisation_members/birthdays', 'index');
        Route::get('organisation_members/birthdays/summary', 'summary');
    });

    Route::controller(AnniversaryController::class)->group(function () {
        Route::get('organisation_member_anniversaries/upcoming', 'index');
    });

    Route::post('organisation_accounts/{organisationAccount}/activations', AccountActivationController::class);
    Route::post('organisation_accounts/{organisationAccount}/password_changes', AccountPasswordChangeController::class)->middleware('not-impersonating');

    Route::apiResource('organisation_accounts', OrganisationAccountController::class);
    Route::apiResource('organisation_branches', OrganisationBranchController::class);
    Route::apiResource('organisation_branch_contacts', OrganisationBranchContactController::class);
    Route::apiResource('organisation_file_imports', OrganisationFileImportController::class);
    Route::apiResource('organisation_members', OrganisationMemberController::class)->names('api.organisation_members');
    Route::apiResource('organisation_member_categories', OrganisationMemberCategoryController::class);
    Route::apiResource('organisation_member_imports', OrganisationMemberImportController::class);
    Route::apiResource('organisation_invoices', OrganisationInvoiceController::class);
    Route::apiResource('organisation_invoice_items', OrganisationInvoiceItemController::class);
    Route::apiResource('organisation_invoice_payments', OrganisationInvoicePaymentController::class);
    Route::apiResource('organisation_roles', OrganisationRoleController::class);
    Route::apiResource('organisation_setting_types', OrganisationSettingTypeController::class);
    Route::apiResource('organisation_settings', OrganisationSettingController::class);
    Route::apiResource('organisation_subscriptions', OrganisationSubscriptionController::class);
    Route::apiResource('organisation_groups', OrganisationGroupController::class);
    Route::apiResource('organisation_group_types', OrganisationGroupTypeController::class);
    Route::apiResource('organisation_group_leaders', OrganisationGroupLeaderController::class);
    Route::apiResource('organisation_member_groups', OrganisationMemberGroupController::class);
    Route::apiResource('organisation_registration_forms', OrganisationRegistrationFormController::class);
    Route::apiResource('organisation_payment_platforms', OrganisationPaymentPlatformController::class);
    Route::apiResource('organisation_member_category_settings', OrganisationMemberCategorySettingController::class)->parameters([
        'organisation_member_category_settings' => 'setting'
    ]);
    Route::apiResource('organisation_anniversaries', OrganisationAnniversaryController::class);
    Route::apiResource('organisation_member_anniversaries', OrganisationMemberAnniversaryController::class);

    Route::get('events/{event}/attendees', [EventController::class, 'attendees']);
    Route::get('events/statistics', [EventController::class, 'attendanceStatistics']);
    Route::apiResource('calendars', CalendarController::class);
    Route::apiResource('events', EventController::class);
    Route::apiResource('event_attendees', EventAttendeeController::class);
    Route::apiResource('event_sessions', EventSessionController::class);
    Route::apiResource('event_reminders', EventReminderController::class);
    Route::apiResource('event_reminder_broadcasts', EventReminderBroadcastController::class);

    Route::apiResource('member_category_settings', MemberCategorySettingController::class);

    Route::get('sms/summary', SummaryController::class);
    Route::apiResource('sms_accounts', SmsAccountController::class);
    Route::apiResource('sms_account_messages', SmsAccountMessageController::class);
    Route::apiResource('sms_account_topups', SmsAccountTopupController::class);
    Route::apiResource('sms_credits', SmsCreditController::class);
    Route::apiResource('sms_broadcasts', SmsBroadcastController::class);

    Route::get('sms_broadcast_lists/filters', [SmsBroadcastListController::class, 'filters']);
    Route::get('sms_broadcast_lists/preview/{smsBroadcastList}', [SmsBroadcastListController::class, 'preview']);
    Route::apiResource('sms_broadcast_lists', SmsBroadcastListController::class);

    Route::get('contributions/available_years', [ContributionController::class, 'getAvailableContributionYears']);
    Route::post('contributions/batch', [ContributionController::class, 'batch']);
    Route::apiResource('contribution_types', ContributionTypeController::class);
    Route::apiResource('contribution_payment_types', ContributionPaymentTypeController::class);
    Route::apiResource('contributions', ContributionController::class);

    Route::apiResource('contribution_receipts', ContributionReceiptController::class);
    Route::apiResource('contribution_receipt_settings', ContributionReceiptSettingController::class)->only(['index', 'store', 'update']);

    Route::prefix('contribution_summaries')->controller(ContributionSummaryReportController::class)->group(function() {
        Route::get('/', 'index');
        Route::get('/weekly_breakdown', 'breakdownByWeek');
        Route::get('/totals_by_category', 'totalsByCategory');
        Route::get('/category_breakdown', 'categoryBreakdown');
        Route::get('/trend_report', 'getTrendReport');
        Route::post('/rebuild', 'rebuild');
    });

    Route::prefix('expense_summaries')->controller(ExpenseSummaryReportController::class)->group(function() {
        Route::get('trend_report', 'getTrendReport');
        Route::get('category_breakdown', 'categoryBreakdown');
    });

    Route::prefix('finance_reporting')->group(function() {
        Route::get('/non_contributing_members', NonContributingMembersController::class);
        Route::get('/income_summary', IncomeSummaryController::class);
        Route::get('/top_contributors', TopContributorsController::class);
        Route::get('/monthly_consolidated_report', MonthlyConsolidatedReportController::class);
        Route::get('/contributors_by_type', ContributorsByTypeController::class);
        Route::get('/income_and_expenditure_report', IncomeAndExpenditureReportController::class);
        Route::get('/expense_requests_report', ExpenseRequestsReportController::class);
        Route::get('/expense_ledger', ExpenseLedgerController::class);
        Route::get('/dues_arrears', DuesArrearsController::class);
        Route::get('/account_statement', AccountStatementController::class);
    });

    Route::apiResource('/expenses', ExpenseController::class);
    Route::apiResource('/expense_types', ExpenseTypeController::class);
    Route::apiResource('/expense_accounts', ExpenseAccountController::class);
    Route::apiResource('/expense_requests', ExpenseRequestController::class);
    Route::apiResource('/expense_request_items', ExpenseRequestItemController::class);

    Route::get('/tags/types', [TagController::class, 'getTypes']); 
    Route::apiResource('/tags', TagController::class);
});

// Allow for SSE notifications subscription
Route::get('notifications/subscribe/{member_id}', [NotificationController::class, 'subscribe']);

/**
 * Platform administration. No multi-tenant: the X-Tenant-Id header is ignored here.
 */
Route::prefix('admin')->middleware(['auth:api', 'system-admin'])->group(function () {
    Route::post('server_logs/link', [\App\Http\Controllers\Admin\ServerLogController::class, 'link']);

    Route::get('stats', [Admin\StatsController::class, 'index']);

    Route::get('organisations', [Admin\OrganisationController::class, 'index']);
    Route::get('organisations/{id}', [Admin\OrganisationController::class, 'show']);
    Route::put('organisations/{id}', [Admin\OrganisationController::class, 'update']);
    Route::delete('organisations/{id}', [Admin\OrganisationController::class, 'destroy']);
    Route::post('organisations/{id}/activation', [Admin\OrganisationController::class, 'activation']);
    Route::post('organisations/{id}/subscription', [Admin\OrganisationController::class, 'subscription']);
    Route::post('organisations/{id}/sms_credits', [Admin\OrganisationController::class, 'smsCredits']);

    Route::get('member_accounts', [Admin\MemberAccountController::class, 'index']);
    Route::get('member_accounts/{id}', [Admin\MemberAccountController::class, 'show']);
    Route::put('member_accounts/{id}', [Admin\MemberAccountController::class, 'update']);
    Route::delete('member_accounts/{id}', [Admin\MemberAccountController::class, 'destroy']);
    Route::post('member_accounts/{id}/password_reset', [Admin\MemberAccountController::class, 'passwordReset']);

    Route::get('invoices', [Admin\InvoiceController::class, 'index']);
    Route::get('invoices/{id}', [Admin\InvoiceController::class, 'show']);
    Route::post('invoices/{id}/payments', [Admin\InvoiceController::class, 'recordPayment']);
    Route::delete('invoices/{id}', [Admin\InvoiceController::class, 'destroy']);
    Route::get('payment_types', [Admin\InvoiceController::class, 'paymentTypes']);

    Route::post('impersonations/{memberAccount}', [Admin\ImpersonationController::class, 'store']);
    Route::get('activity_logs/search', [ActivityLogController::class, 'search']);
    Route::get('activity_logs/log_groups', [ActivityLogController::class, 'logGroups']);
});
