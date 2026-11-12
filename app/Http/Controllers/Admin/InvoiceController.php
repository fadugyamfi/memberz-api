<?php

namespace App\Http\Controllers\Admin;

use App\Models\OrganisationInvoice;
use App\Models\OrganisationInvoicePayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InvoiceController extends AdminController
{
    private function with(): array
    {
        return [
            'organisation' => fn ($o) => $o->withoutGlobalScopes(),
            'currency', 'transactionType', 'memberAccount.member',
        ];
    }

    public function index(Request $request)
    {
        $q = OrganisationInvoice::query()->where('deleted', 0)
            ->with($this->with())->withSum('organisationInvoicePayments as total_paid', 'amount')
            ->orderByDesc('modified');

        if ($request->filled('paid')) {
            $q->where('paid', (int) $request->input('paid'));
        }
        if ($request->filled('organisation_id')) {
            $q->where('organisation_id', (int) $request->input('organisation_id'));
        }
        if ($term = $request->input('term')) {
            $q->where(fn ($w) => $w->where('invoice_no', 'like', "%{$term}%")
                ->orWhereHas('organisation', fn ($o) => $o->withoutGlobalScopes()->where('name', 'like', "%{$term}%")));
        }

        return $this->paged($request, $q);
    }

    public function show(int $id)
    {
        $invoice = OrganisationInvoice::where('deleted', 0)
            ->with($this->with() + [
                'organisationInvoiceItems',
                'organisationInvoicePayments' => fn ($p) => $p->with('memberAccount.member'),
            ])->withSum('organisationInvoicePayments as total_paid', 'amount')->findOrFail($id);

        $names = DB::table('payment_types')->pluck('name', 'id');
        $invoice->organisationInvoicePayments->each(fn ($p) => $p->setAttribute('payment_type_name', $names[$p->payment_type_id] ?? null));

        return new JsonResource($invoice);
    }

    public function recordPayment(Request $request, int $id)
    {
        $data = $request->validate([
            'payment_type_id' => 'required|exists:payment_types,id',
            'amount' => 'required|numeric|gt:0',
            'payment_date' => 'required|date',
            'payee_name' => 'required|string',
            'notes' => 'nullable|string',
        ]);

        $invoice = OrganisationInvoice::findOrFail($id);
        abort_if($invoice->deleted || $invoice->isPaid(), 422, 'Invoice is already paid or deleted');

        OrganisationInvoicePayment::create($data + [
            'organisation_invoice_id' => $invoice->id,
            'member_account_id' => Auth::id(),
        ]);

        if ($invoice->organisationInvoicePayments()->sum('amount') >= $invoice->total_due) {
            $invoice->markPaid();
        }

        $this->audit($invoice, 'invoice.payment_recorded', "Recorded payment of {$data['amount']} on invoice {$invoice->invoice_no}", $data);

        return $this->show($invoice->id);
    }

    public function destroy(int $id)
    {
        $invoice = OrganisationInvoice::where('deleted', 0)->findOrFail($id);
        abort_if($invoice->isPaid(), 422, 'Paid invoices cannot be cancelled');

        $invoice->forceFill(['deleted' => 1, 'deleted_by' => Auth::id()])->save();
        $this->audit($invoice, 'invoice.cancelled', "Cancelled invoice {$invoice->invoice_no}");

        return response()->json([
            'message' => 'Invoice cancelled. Any current subscription linked to it is unchanged: change the plan separately if needed.',
        ]);
    }

    public function paymentTypes()
    {
        return response()->json(['data' => DB::table('payment_types')->where('active', 1)->get(['id', 'name', 'code'])]);
    }
}
