<?php

namespace App\Http\Controllers\Operational;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\TransportTransaction;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function create(TransportTransaction $transaction): View
    {
        abort_unless($transaction->status->value !== 'cancelled', 403);

        return view('petugas_operasional.invoices.form', [
            'transaction' => $transaction->load('vendor'),
            'invoice' => new Invoice([
                'invoice_date' => now()->toDateString(),
                'payment_status' => 'unrecorded',
            ]),
        ]);
    }

    public function edit(TransportTransaction $transaction, Invoice $invoice): View
    {
        abort_unless($invoice->transport_transaction_id === $transaction->id, 404);
        abort_unless($transaction->status->value !== 'cancelled', 403);

        return view('petugas_operasional.invoices.form', [
            'transaction' => $transaction->load('vendor'),
            'invoice' => $invoice,
        ]);
    }

    public function store(Request $request, TransportTransaction $transaction, AuditTrail $auditTrail): RedirectResponse
    {
        abort_unless($transaction->status->value !== 'cancelled', 403);
        $data = $this->validatedData($request);
        $this->ensureInvoiceHasInformation($data);

        DB::transaction(function () use ($data, $transaction, $request, $auditTrail): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $invoice = $locked->invoices()->create([
                ...$data,
                'recorded_by' => $request->user()->id,
            ]);
            $auditTrail->record('invoice.recorded', $invoice, [
                'transaction_number' => $locked->transaction_number,
                'invoice_number' => $invoice->invoice_number,
                'invoice_date' => $invoice->invoice_date?->toDateString(),
                'service_cost' => $invoice->service_cost,
                'billed_amount' => $invoice->billed_amount,
                'payment_status' => $invoice->payment_status,
            ]);
        });

        return redirect()->route('transactions.show', $transaction)->with('status', 'Administrasi tagihan berhasil dicatat.');
    }

    public function update(Request $request, TransportTransaction $transaction, Invoice $invoice, AuditTrail $auditTrail): RedirectResponse
    {
        abort_unless($invoice->transport_transaction_id === $transaction->id, 404);
        abort_unless($transaction->status->value !== 'cancelled', 403);

        $data = $this->validatedData($request, $invoice);
        $this->ensureInvoiceHasInformation($data);

        DB::transaction(function () use ($data, $invoice, $request, $auditTrail): void {
            $locked = Invoice::whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            $before = [
                'invoice_number' => $locked->invoice_number,
                'invoice_date' => $locked->invoice_date?->toDateString(),
                'service_cost' => $locked->service_cost,
                'billed_amount' => $locked->billed_amount,
                'payment_status' => $locked->payment_status,
                'payment_reference' => $locked->payment_reference,
                'paid_at' => $locked->paid_at?->toDateString(),
            ];
            $locked->update($data);
            $auditTrail->record('invoice.updated', $locked, [
                'before' => $before,
                'after' => $data,
            ], $data['administrative_note'] ?? null);
        });

        return redirect()->route('transactions.show', $transaction)->with('status', 'Administrasi invoice atau pembayaran berhasil diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Invoice $invoice = null): array
    {
        $uniqueInvoiceNumber = \Illuminate\Validation\Rule::unique('invoices', 'invoice_number')->ignore($invoice?->id);

        return $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:100', $uniqueInvoiceNumber],
            'invoice_date' => ['nullable', 'date'],
            'service_cost' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            'billed_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            'payment_status' => ['required', 'in:unrecorded,pending,paid,cancelled'],
            'payment_reference' => ['nullable', 'string', 'max:120', 'required_if:payment_status,paid'],
            'paid_at' => ['nullable', 'date', 'required_if:payment_status,paid'],
            'administrative_note' => ['nullable', 'string', 'max:2000', 'required_if:payment_status,cancelled'],
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function ensureInvoiceHasInformation(array $data): void
    {
        if (
            blank($data['invoice_number'] ?? null)
            && blank($data['invoice_date'] ?? null)
            && blank($data['service_cost'] ?? null)
            && blank($data['billed_amount'] ?? null)
            && $data['payment_status'] === 'unrecorded'
            && blank($data['payment_reference'] ?? null)
        ) {
            throw ValidationException::withMessages([
                'invoice_number' => 'Isi setidaknya satu informasi biaya, invoice, atau administrasi pembayaran.',
            ]);
        }
    }
}
