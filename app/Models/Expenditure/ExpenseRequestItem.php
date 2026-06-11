<?php

namespace App\Models\Expenditure;

use App\Models\ApiModel;
use App\Models\Currency;
use App\Models\Organisation;
use App\Traits\LogModelActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use NunoMazer\Samehouse\BelongsToTenants;

class ExpenseRequestItem extends ApiModel
{
    use HasFactory;
    use SoftDeletes;
    use BelongsToTenants;
    use LogModelActivity;

    protected $fillable = [
        'organisation_id',
        'expense_request_id',
        'expense_type_id',
        'description',
        'currency_id',
        'quantity',
        'unit_price',
        'amount',
        'total'
    ];


    public function organisation() {
        return $this->belongsTo(Organisation::class);
    }

    public function expenseRequest() {
        return $this->belongsTo(ExpenseRequest::class);
    }

    public function currency() {
        return $this->belongsTo(Currency::class);
    }

    public function expenseType() {
        return $this->belongsTo(ExpenseType::class);
    }
}
