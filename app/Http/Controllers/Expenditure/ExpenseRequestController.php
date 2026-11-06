<?php

namespace App\Http\Controllers\Expenditure;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expenditure\StoreExpenseRequestRequest;
use App\Http\Requests\Expenditure\UpdateExpenseRequestRequest;
use App\Models\Expenditure\ExpenseRequest;
use Illuminate\Support\Facades\Log;
use LaravelApiBase\Http\Controllers\ApiControllerBehavior;

/**
 * @group Expenditure - Expense Requests
 */
class ExpenseRequestController extends Controller
{
    use ApiControllerBehavior {
        store as apiStore;
        update as apiUpdate;
    }

    public function __construct(ExpenseRequest $expenseRequest) {
        $this->setApiModel($expenseRequest);
    }


    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\Expenditure\StoreExpenseRequestRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreExpenseRequestRequest $request)
    {
        $response = $this->apiStore($request);

        // if request has items, create them
        if ($request->has('items')) {
            $expenseData = $response->toArray(request());
            $expenseRequest = $this->Model::find($expenseData['id']);

            foreach ($request->items as $item) {
                $expenseRequest->items()->create([
                    'organisation_id' => $request->organisation_id,
                    'description' => $item['description'],
                    'currency_id' => $item['currency_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total' => $item['total'],
                    'expense_type_id' => $item['expense_type_id'] ?? null
                ]);
            }
        }

        return $response;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\Expenditure\UpdateExpenseRequestRequest  $request
     * @param  \App\Models\Expenditure\ExpenseRequest  $expenseRequest
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateExpenseRequestRequest $request, ExpenseRequest $expenseRequest)
    {
        $response = $this->apiUpdate($request, $expenseRequest->id);

        // if request has items, update them
        if ($request->has('items')) {
            $expenseData = $response->toArray(request());
            $expenseRequest = $this->Model::find($expenseData['id']);
            $expenseRequest->items()->delete();
            
            foreach ($request->items as $item) {
                $expenseRequest->items()->create([
                    'organisation_id' => $request->organisation_id,
                    'description' => $item['description'],
                    'currency_id' => $item['currency_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total' => $item['total'],
                    'expense_type_id' => $item['expense_type_id'] ?? null
                ]);
            }
        }

        return $response;
    }

}
