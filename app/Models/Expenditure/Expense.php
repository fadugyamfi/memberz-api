<?php

namespace App\Models\Expenditure;

use Spatie\Activitylog\LogOptions;
use NunoMazer\Samehouse\BelongsToTenants;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogModelActivity;
use App\Models\{ApiModel, Currency, Organisation, OrganisationFileImport, OrganisationMember};
use Illuminate\Database\Eloquent\Builder;

class Expense extends ApiModel
{
    use BelongsToTenants;
    use LogModelActivity;
    use SoftDeletes;

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'expenses';

    /**
     * Attributes that should be mass-assignable.
     *
     * @var array
     */
    protected $fillable = [
        'organisation_id', 'expense_type_id', 'expense_request_id', 
        'organisation_member_id', 'description', 'account_id', 
        'cheque_number', 'transaction_type', 'transaction_dt', 
        'amount', 'currency_id', 'organisation_file_import_id'
    ];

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
    protected $casts = [
        'transaction_type' => 'string',
        'transaction_dt' => 'datetime',
    ];

    /**
     * The attributes that should be mutated to dates.
     *
     * @var array
     */
    protected $dates = [];


    public function organisation()
    {
        return $this->belongsTo(Organisation::class);
    }

    public function expenseType()
    {
        return $this->belongsTo(ExpenseType::class);
    }

    public function organisationMember()
    {
        return $this->belongsTo(OrganisationMember::class);
    }

    public function account()
    {
        return $this->belongsTo(ExpenseAccount::class, 'account_id');
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function organisationFileImport()
    {
        return $this->belongsTo(OrganisationFileImport::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        $amount = $this->currency?->currency_code . ' '. $this->amount;
        $transactionType = $this->transaction_type;
        $expenseType = $this->expenseType?->name;

        if( !$expenseType && $transactionType == 'CREDIT' ) {
            $expenseType = __('Deposit');
        }

        return LogOptions::defaults()
            ->useLogName('expenditure')
            ->logAll()
            ->setDescriptionForEvent(function ($eventName) use ($amount, $expenseType, $transactionType) {
                $params = [
                    'amount' => $amount,
                    'type' => $expenseType,
                    'transaction_type' => $transactionType
                ];

                if ($eventName == 'created') {
                    return __("Recorded ':transaction_type' - ':type' expense with the amount ':amount'", $params);
                }

                if ($eventName == 'updated') {
                    return __("Updated ':transaction_type' - ':type' expense with the amount ':amount'", $params);
                }

                if ($eventName == 'deleted') {
                    return __("Deleted ':transaction_type' - ':type' expense with the amount ':amount'", $params);
                }
            });
    }

    public function scopeByCurrencyId(Builder $query, int $currency_id) : Builder {
        return $query->where( $this->getTable() . '.currency_id', $currency_id);
    }

    public function scopeExpenditure(Builder $query): Builder {
        return $query->where('expenses.transaction_type', 'Debit')
            ->whereNotNull('expenses.expense_type_id');
    }
}
