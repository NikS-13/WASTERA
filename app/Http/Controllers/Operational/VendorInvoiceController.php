<?php

namespace App\Http\Controllers\Operational;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TransportTransaction;
use App\Models\Vendor;
use App\Models\VendorBankAccount;
use App\Models\VendorInvoice;
use App\Models\VendorInvoiceDocumentVersion;
use App\Models\VendorInvoicePayment;
use App\Models\VendorRate;
use App\Services\AuditTrail;
use App\Services\XenditPayoutGateway;
use App\Services\XenditPayoutStatusSynchronizer;
use App\Support\VendorRateCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OverflowException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VendorInvoiceController extends Controller
{
    public function __construct(private readonly VendorRateCalculator $vendorRateCalculator) {}

    public function create(TransportTransaction $transaction): View
    {
        abort_if($transaction->status->value === 'cancelled', 403);
        abort_unless(
            $transaction->isReadyForVendorInvoice(),
            403,
            'Invoice dapat dicatat setelah pengangkutan selesai dan vendor mengirim tagihan.',
        );
        abort_if($this->hasActiveInvoice($transaction), 403, 'Transaksi sudah tercakup invoice yang belum dibatalkan.');

        $transactions = TransportTransaction::query()
            ->where('vendor_id', $transaction->vendor_id)
            ->where('waste_type_id', $transaction->waste_type_id)
            ->where('status', TransactionStatus::Approved)
            ->whereDoesntHave('vendorInvoices', fn (Builder $query) => $query->whereNotIn('vendor_invoices.status', ['cancelled', 'unrecorded']))
            ->with(['vehicle', 'wasteType', 'currentWeighing'])
            ->orderByDesc('scheduled_at')
            ->get()
            ->filter(fn (TransportTransaction $candidate): bool => $candidate->isReadyForVendorInvoice())
            ->values();

        $knownServiceCosts = DB::table('vendor_invoice_transactions')
            ->whereIn('transport_transaction_id', $transactions->modelKeys())
            ->whereNotNull('service_cost')
            ->select('transport_transaction_id')
            ->selectRaw('SUM(service_cost) as service_cost_total')
            ->groupBy('transport_transaction_id')
            ->pluck('service_cost_total', 'transport_transaction_id');

        $scheduledDate = $transaction->scheduled_at->timezone('Asia/Jakarta')->toDateString();
        $availableVendorRates = VendorRate::query()
            ->where('vendor_id', $transaction->vendor_id)
            ->where('waste_type_id', $transaction->waste_type_id)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $scheduledDate)
            ->with('wasteType')
            ->orderBy('waste_type_id')
            ->orderByDesc('effective_from')
            ->get()
            ->filter(fn (VendorRate $rate): bool => $rate->effective_to === null || $rate->effective_to->toDateString() >= $scheduledDate)
            ->values();

        return view('petugas_operasional.invoices.form', [
            'transaction' => $transaction->load('vendor'),
            'invoice' => new VendorInvoice([
                'invoice_date' => now('Asia/Jakarta')->toDateString(),
                'status' => 'received',
            ]),
            'transactions' => $transactions,
            'knownServiceCosts' => $knownServiceCosts,
            'availableVendorRates' => $availableVendorRates,
        ]);
    }

    public function store(Request $request, TransportTransaction $transaction, AuditTrail $auditTrail): RedirectResponse
    {
        abort_if($transaction->status->value === 'cancelled', 403);
        $data = $this->validatedInvoiceData($request);
        $invoiceDocument = $data['invoice_document'];
        unset($data['invoice_document']);

        if (! $invoiceDocument instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'invoice_document' => 'Unggah dokumen invoice asli dari vendor.',
            ]);
        }

        $transactionIds = array_values(array_unique(array_map('intval', $data['transaction_ids'])));

        if (! in_array($transaction->id, $transactionIds, true)) {
            throw ValidationException::withMessages([
                'transaction_ids' => 'Transaksi yang membuka formulir wajib dimasukkan ke invoice.',
            ]);
        }

        $vendorRateId = filled($data['vendor_rate_id'] ?? null) ? (int) $data['vendor_rate_id'] : null;
        $vendorRate = $vendorRateId !== null
            ? VendorRate::query()
                ->whereKey($vendorRateId)
                ->where('vendor_id', $transaction->vendor_id)
                ->where('is_active', true)
                ->first()
            : null;

        if ($vendorRateId !== null && $vendorRate === null) {
            throw ValidationException::withMessages([
                'vendor_rate_id' => 'Tarif harus aktif dan terdaftar untuk vendor transaksi ini.',
            ]);
        }

        $totalCents = 0;
        $allocations = [];
        $rateSnapshots = [];

        if ($vendorRate !== null) {
            foreach ($transactionIds as $transactionId) {
                $selectedTransaction = TransportTransaction::query()
                    ->with('currentWeighing')
                    ->findOrFail($transactionId);

                if ((int) $selectedTransaction->waste_type_id !== (int) $vendorRate->waste_type_id) {
                    throw ValidationException::withMessages([
                        'vendor_rate_id' => 'Tarif pilihan tidak berlaku untuk seluruh pengangkutan yang dipilih.',
                    ]);
                }

                $weighing = $selectedTransaction->currentWeighing;
                $netWeight = $weighing?->net_weight;
                if ($weighing === null || $weighing->gross_weight === null || $weighing->tare_weight === null || $netWeight === null) {
                    throw ValidationException::withMessages([
                        'vendor_rate_id' => 'Data Tara, Bruto, dan Netto terverifikasi belum lengkap untuk salah satu pengangkutan yang dipilih.',
                    ]);
                }

                $effectiveDate = $selectedTransaction->scheduled_at->timezone('Asia/Jakarta')->toDateString();
                if ($vendorRate->effective_from->toDateString() > $effectiveDate
                    || ($vendorRate->effective_to !== null && $vendorRate->effective_to->toDateString() < $effectiveDate)) {
                    throw ValidationException::withMessages([
                        'vendor_rate_id' => 'Tarif pilihan tidak berlaku pada jadwal salah satu pengangkutan yang dipilih.',
                    ]);
                }

                try {
                    $calculatedCents = $this->vendorRateCalculator->calculateCents(
                        (string) $netWeight,
                        (string) $vendorRate->rate,
                    );
                } catch (OverflowException $exception) {
                    throw ValidationException::withMessages([
                        'vendor_rate_id' => $exception->getMessage(),
                    ]);
                }

                $invoiceAmount = $data['allocations'][$transactionId] ?? null;

                if ($invoiceAmount === null || $invoiceAmount === '') {
                    throw ValidationException::withMessages([
                        "allocations.{$transactionId}" => 'Isi porsi tagihan sesuai invoice resmi vendor.',
                    ]);
                }

                $invoiceAmountCents = $this->amountToCents((string) $invoiceAmount);
                $totalCents += $invoiceAmountCents;
                if ($totalCents > 999999999999999) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Total invoice melebihi batas nilai yang dapat disimpan.',
                    ]);
                }

                $allocations[$transactionId] = $this->centsToAmount($invoiceAmountCents);
                $rateSnapshots[$transactionId] = [
                    'vendor_rate_id' => $vendorRate->id,
                    'tariff_rate' => number_format((float) $vendorRate->rate, 2, '.', ''),
                    'tariff_effective_from' => $vendorRate->effective_from->toDateString(),
                    'weighing_record_id' => $weighing->id,
                    'tare_weight' => (string) $weighing->tare_weight,
                    'gross_weight' => (string) $weighing->gross_weight,
                    'net_weight' => (string) $netWeight,
                    'calculated_amount' => $this->centsToAmount($calculatedCents),
                ];
            }
        } else {
            foreach ($transactionIds as $transactionId) {
                $billedAmount = $data['allocations'][$transactionId] ?? null;

                if ($billedAmount === null || $billedAmount === '') {
                    throw ValidationException::withMessages([
                        "allocations.{$transactionId}" => 'Isi alokasi tagihan untuk setiap transaksi yang dipilih.',
                    ]);
                }

                $totalCents += $this->amountToCents((string) $billedAmount);
                if ($totalCents > 999999999999999) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Total invoice melebihi batas nilai yang dapat disimpan.',
                    ]);
                }
                $allocations[$transactionId] = (string) $billedAmount;
            }
        }

        if ($totalCents === 0) {
            throw ValidationException::withMessages([
                'allocations' => 'Total invoice resmi vendor harus lebih besar dari nol.',
            ]);
        }

        $storedDocument = $this->storeInvoiceDocument($invoiceDocument);

        try {
            DB::transaction(function () use (
                $data,
                $transaction,
                $transactionIds,
                $totalCents,
                $allocations,
                $request,
                $auditTrail,
                $storedDocument,
                $vendorRate,
                $rateSnapshots,
            ): void {
            $lockedTransactions = TransportTransaction::query()
                ->whereIn('id', $transactionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (
                $lockedTransactions->count() !== count($transactionIds)
                || $lockedTransactions->contains(fn (TransportTransaction $item): bool => $item->vendor_id !== $transaction->vendor_id || ! $item->isReadyForVendorInvoice())
            ) {
                throw ValidationException::withMessages([
                    'transaction_ids' => 'Pilih pengangkutan yang sudah selesai milik vendor yang sama.',
                ]);
            }

            $lockedVendorRate = $vendorRate === null
                ? null
                : VendorRate::query()->whereKey($vendorRate->id)->lockForUpdate()->first();

            if ($vendorRate !== null && (
                $lockedVendorRate === null
                || ! $lockedVendorRate->is_active
                || (int) $lockedVendorRate->vendor_id !== (int) $transaction->vendor_id
                || (string) $lockedVendorRate->rate !== (string) $vendorRate->rate
            )) {
                throw ValidationException::withMessages([
                    'vendor_rate_id' => 'Tarif berubah atau tidak lagi aktif. Muat ulang formulir sebelum menyimpan.',
                ]);
            }

            foreach ($lockedTransactions as $item) {
                if ($this->hasActiveInvoice($item)) {
                    throw ValidationException::withMessages([
                        'transaction_ids' => "Transaksi {$item->transaction_number} sudah tercakup invoice aktif.",
                    ]);
                }

                if ($lockedVendorRate !== null) {
                    $currentWeighing = $item->currentWeighing()->lockForUpdate()->first();
                    $snapshot = $rateSnapshots[$item->id];
                    $effectiveDate = $item->scheduled_at->timezone('Asia/Jakarta')->toDateString();

                    if (
                        $currentWeighing === null
                        || (int) $currentWeighing->id !== (int) $snapshot['weighing_record_id']
                        || (string) $currentWeighing->tare_weight !== $snapshot['tare_weight']
                        || (string) $currentWeighing->gross_weight !== $snapshot['gross_weight']
                        || (string) $currentWeighing->net_weight !== $snapshot['net_weight']
                        || (int) $lockedVendorRate->waste_type_id !== (int) $item->waste_type_id
                        || $lockedVendorRate->effective_from->toDateString() > $effectiveDate
                        || ($lockedVendorRate->effective_to !== null
                            && $lockedVendorRate->effective_to->toDateString() < $effectiveDate)
                    ) {
                        throw ValidationException::withMessages([
                            'vendor_rate_id' => 'Tarif atau hasil timbang berubah. Muat ulang formulir dan periksa kembali sebelum menyimpan.',
                        ]);
                    }
                }
            }

            $existingCosts = DB::table('vendor_invoice_transactions')
                ->whereIn('transport_transaction_id', $transactionIds)
                ->whereNotNull('service_cost')
                ->select('transport_transaction_id')
                ->selectRaw('SUM(service_cost) as service_cost_total')
                ->groupBy('transport_transaction_id')
                ->pluck('service_cost_total', 'transport_transaction_id');

            $invoice = VendorInvoice::create([
                'vendor_id' => $transaction->vendor_id,
                'invoice_number' => filled($data['invoice_number'] ?? null) ? trim($data['invoice_number']) : null,
                'invoice_date' => now('Asia/Jakarta')->toDateString(),
                'due_date' => $data['due_date'] ?? null,
                'total_amount' => $this->centsToAmount($totalCents),
                'status' => 'received',
                'administrative_note' => $data['administrative_note'] ?? null,
                'recorded_by' => $request->user()->id,
            ]);
            $documentVersion = $this->recordInvoiceDocumentVersion($invoice, $storedDocument, $request, $auditTrail);

            foreach ($lockedTransactions as $item) {
                if ($vendorRate !== null) {
                    $invoice->transactions()->attach($item->id, [
                        'service_cost' => null,
                        'billed_amount' => $allocations[$item->id],
                        'tariff_rate' => $rateSnapshots[$item->id]['tariff_rate'],
                        'tariff_effective_from' => $rateSnapshots[$item->id]['tariff_effective_from'],
                        'net_weight' => $rateSnapshots[$item->id]['net_weight'],
                    ]);
                } else {
                    $serviceCost = $existingCosts->has($item->id)
                        ? null
                        : ($data['service_costs'][$item->id] ?? null);

                    if ($serviceCost === null || $serviceCost === '') {
                        if (! $existingCosts->has($item->id)) {
                            throw ValidationException::withMessages([
                                "service_costs.{$item->id}" => "Isi biaya layanan untuk transaksi {$item->transaction_number}.",
                            ]);
                        }
                    } else {
                        $serviceCost = (string) $serviceCost;
                    }

                    $invoice->transactions()->attach($item->id, [
                        'service_cost' => $serviceCost,
                        'billed_amount' => $allocations[$item->id],
                    ]);
                }
            }

            $auditTrail->record('vendor_invoice.recorded', $invoice, [
                'vendor_id' => $invoice->vendor_id,
                'invoice_number' => $invoice->invoice_number,
                'transaction_ids' => $transactionIds,
                'total_amount' => $invoice->total_amount,
                'invoice_document_version' => $documentVersion->version,
                'tariff_calculations' => array_map(
                    static fn (array $snapshot): array => [
                        'vendor_rate_id' => $snapshot['vendor_rate_id'],
                        'tariff_rate' => $snapshot['tariff_rate'],
                        'tariff_effective_from' => $snapshot['tariff_effective_from'],
                        'weighing_record_id' => $snapshot['weighing_record_id'],
                        'tare_weight' => $snapshot['tare_weight'],
                        'gross_weight' => $snapshot['gross_weight'],
                        'net_weight' => $snapshot['net_weight'],
                        'calculated_amount' => $snapshot['calculated_amount'],
                    ],
                    $rateSnapshots,
                ),
            ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('transport_documents')->delete($storedDocument['storage_path']);

            throw $exception;
        }

        return redirect()->route('transactions.show', $transaction)
            ->with('status', 'Invoice vendor dan alokasi per transaksi berhasil dicatat.');
    }

    public function edit(
        Request $request,
        TransportTransaction $transaction,
        VendorInvoice $invoice,
        XenditPayoutGateway $xendit,
        XenditPayoutStatusSynchronizer $statusSynchronizer,
    ): View {
        abort_unless($invoice->vendor_id === $transaction->vendor_id, 404);
        abort_unless($invoice->transactions()->whereKey($transaction->id)->exists(), 404);

        $invoice->load([
            'vendor.bankAccounts',
            'recorder',
            'transactions.vehicle',
            'transactions.wasteType',
            'payments.recorder',
            'payments.vendorBankAccount',
            'documentVersions.uploader',
        ]);
        $tariffCalculatedAmounts = $invoice->transactions
            ->filter(fn (TransportTransaction $item): bool => is_numeric($item->pivot->tariff_rate)
                && is_numeric($item->pivot->net_weight))
            ->mapWithKeys(fn (TransportTransaction $item): array => [
                $item->id => $this->centsToAmount($this->vendorRateCalculator->calculateCents(
                    (string) $item->pivot->net_weight,
                    (string) $item->pivot->tariff_rate,
                )),
            ]);
        $xenditStatusSyncErrors = [];

        foreach ($invoice->payments as $payment) {
            if ($payment->payment_provider === 'xendit' && $payment->status === 'processing') {
                $errorMessage = $statusSynchronizer->refresh($payment, $request->user());

                if ($errorMessage !== null) {
                    $xenditStatusSyncErrors[] = $errorMessage;
                }
            }
        }

        $invoice->load(['payments.recorder', 'payments.vendorBankAccount']);
        $vendor = $invoice->vendor;
        $xenditVendorReadiness = $this->xenditVendorReadiness($vendor, $xendit);
        $paymentIds = $invoice->payments->modelKeys();
        $auditHistory = AuditLog::query()
            ->with('user')
            ->where(function (Builder $query) use ($invoice, $paymentIds): void {
                $query->where(function (Builder $query) use ($invoice): void {
                    $query->where('subject_type', $invoice->getMorphClass())
                        ->where('subject_id', $invoice->getKey());
                });

                if ($paymentIds !== []) {
                    $query->orWhere(function (Builder $query) use ($paymentIds): void {
                        $query->where('subject_type', (new VendorInvoicePayment)->getMorphClass())
                            ->whereIn('subject_id', $paymentIds);
                    });
                }
            })
            ->latest('id')
            ->get();

        return view('petugas_operasional.invoices.form', [
            'transaction' => $transaction->load('vendor'),
            'invoice' => $invoice,
            'transactions' => collect(),
            'knownServiceCosts' => collect(),
            'tariffCalculatedAmounts' => $tariffCalculatedAmounts,
            'xenditPayoutReady' => $xendit->isReady(),
            'xenditPayoutDefaultsReady' => $xendit->payoutDefaults() !== null,
            'xenditProductionMode' => $xendit->isProduction(),
            'xenditVendorReady' => $xenditVendorReadiness['ready'],
            'xenditVendorMissingDetails' => $xenditVendorReadiness['missing'],
            'vendorBankOptions' => $xendit->indonesiaBankOptions(),
            'auditHistory' => $auditHistory,
            'xenditStatusSyncErrors' => $xenditStatusSyncErrors,
        ]);
    }

    public function xenditPayoutForm(VendorInvoice $invoice, XenditPayoutGateway $xendit): View
    {
        $invoice->load(['vendor.bankAccounts', 'payments']);
        $vendor = $invoice->vendor;
        $xenditVendorReadiness = $this->xenditVendorReadiness($vendor, $xendit);

        return view('petugas_operasional.invoices.xendit-payout', [
            'invoice' => $invoice,
            'xenditPayoutReady' => $xendit->isReady(),
            'xenditPayoutDefaultsReady' => $xendit->payoutDefaults() !== null,
            'xenditProductionMode' => $xendit->isProduction(),
            'xenditVendorReady' => $xenditVendorReadiness['ready'],
            'xenditVendorMissingDetails' => $xenditVendorReadiness['missing'],
            'vendorBankOptions' => $xendit->indonesiaBankOptions(),
        ]);
    }

    public function update(Request $request, TransportTransaction $transaction, VendorInvoice $invoice, AuditTrail $auditTrail): RedirectResponse
    {
        abort_unless($invoice->vendor_id === $transaction->vendor_id, 404);
        abort_unless($invoice->transactions()->whereKey($transaction->id)->exists(), 404);

        $this->normalizeAmountInputs($request, ['allocations']);

        $data = $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:100', Rule::unique('vendor_invoices', 'invoice_number')->ignore($invoice->id)],
            'invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'status' => ['required', 'in:received,under_review,awaiting_payment,cancelled'],
            'administrative_note' => ['nullable', 'string', 'max:2000'],
            'invoice_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'allocations' => ['nullable', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
        ], $this->amountValidationMessages());
        $allocationInputs = $data['allocations'] ?? [];
        $invoiceDocument = $request->file('invoice_document');
        unset($data['invoice_document']);
        unset($data['allocations']);
        $storedDocument = $invoiceDocument instanceof UploadedFile
            ? $this->storeInvoiceDocument($invoiceDocument)
            : null;

        try {
            DB::transaction(function () use ($data, $allocationInputs, $invoice, $request, $auditTrail, $storedDocument): void {
            $locked = VendorInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (
                $data['status'] === 'cancelled'
                && $locked->payments()->whereIn('status', ['processing', 'paid'])->exists()
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Invoice dengan pembayaran yang sedang diproses atau sudah dibayar tidak dapat dibatalkan.',
                ]);
            }

            $invoiceLines = DB::table('vendor_invoice_transactions')
                ->where('vendor_invoice_id', $locked->id)
                ->orderBy('transport_transaction_id')
                ->lockForUpdate()
                ->get(['transport_transaction_id', 'billed_amount']);
            $lineIds = $invoiceLines->pluck('transport_transaction_id')->map(fn ($id): int => (int) $id)->all();
            $inputIds = array_map('intval', array_keys($allocationInputs));

            if (array_diff($inputIds, $lineIds) !== []) {
                throw ValidationException::withMessages([
                    'allocations' => 'Porsi tagihan hanya dapat dikoreksi untuk transaksi yang sudah tercantum pada invoice ini.',
                ]);
            }

            $beforeAllocations = $invoiceLines->mapWithKeys(
                fn (object $line): array => [(string) $line->transport_transaction_id => $line->billed_amount],
            )->all();
            $correctedAllocations = [];
            $hasAllocationCorrection = false;

            foreach ($invoiceLines as $line) {
                $transactionId = (int) $line->transport_transaction_id;

                if (! array_key_exists($transactionId, $allocationInputs)
                    && ! array_key_exists((string) $transactionId, $allocationInputs)) {
                    $correctedAllocations[$transactionId] = $line->billed_amount;

                    continue;
                }

                $inputAmount = $allocationInputs[$transactionId] ?? $allocationInputs[(string) $transactionId];
                $inputAmount = $inputAmount === null ? '' : trim((string) $inputAmount);

                if ($inputAmount === '') {
                    if ($line->billed_amount !== null) {
                        throw ValidationException::withMessages([
                            "allocations.{$transactionId}" => 'Isi nilai koreksi atau kembalikan nilai sebelumnya; porsi invoice tidak dapat dikosongkan.',
                        ]);
                    }

                    $correctedAllocations[$transactionId] = null;

                    continue;
                }

                $correctedAllocations[$transactionId] = $inputAmount;
                $hasAllocationCorrection = $hasAllocationCorrection
                    || $line->billed_amount === null
                    || $this->amountToCents((string) $line->billed_amount) !== $this->amountToCents($inputAmount);
            }

            $before = $locked->only(['invoice_number', 'invoice_date', 'due_date', 'total_amount', 'status', 'administrative_note']);

            if ($hasAllocationCorrection) {
                if (in_array(null, $correctedAllocations, true)) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Lengkapi porsi invoice untuk semua transaksi agar total baru dapat dihitung dengan benar.',
                    ]);
                }

                $totalCents = array_sum(array_map(
                    fn (string $amount): int => $this->amountToCents($amount),
                    $correctedAllocations,
                ));

                if ($totalCents === 0) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Total invoice harus lebih besar dari nol.',
                    ]);
                }

                if ($this->sumPaymentCents($locked, ['processing', 'paid']) > $totalCents) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Total baru tidak boleh lebih kecil dari pembayaran yang sudah diproses atau dibayar. Periksa kembali nilai koreksi.',
                    ]);
                }

                foreach ($correctedAllocations as $transactionId => $amount) {
                    DB::table('vendor_invoice_transactions')
                        ->where('vendor_invoice_id', $locked->id)
                        ->where('transport_transaction_id', $transactionId)
                        ->update(['billed_amount' => $amount]);
                }

                $data['total_amount'] = $this->centsToAmount($totalCents);
            }

            $locked->update($data);
            if ($storedDocument !== null) {
                $this->recordInvoiceDocumentVersion($locked, $storedDocument, $request, $auditTrail);
            }
            $properties = [
                'before' => $before,
                'after' => $locked->only(['invoice_number', 'invoice_date', 'due_date', 'total_amount', 'status', 'administrative_note']),
            ];

            if ($hasAllocationCorrection) {
                $properties['allocations'] = [
                    'before' => $beforeAllocations,
                    'after' => $correctedAllocations,
                ];
            }

            $auditTrail->record(
                'vendor_invoice.updated',
                $locked,
                $properties,
                $data['administrative_note'] ?? null,
                $request->user(),
            );
            });
        } catch (\Throwable $exception) {
            if ($storedDocument !== null) {
                Storage::disk('transport_documents')->delete($storedDocument['storage_path']);
            }

            throw $exception;
        }

        return redirect()->route('transactions.invoices.edit', [$transaction, $invoice])
            ->with('status', 'Informasi invoice berhasil diperbarui. Koreksi nilai tagihan tersimpan dalam riwayat perubahan.');
    }

    public function confirmVendorInvoice(
        Request $request,
        TransportTransaction $transaction,
        VendorInvoice $invoice,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        abort_unless($invoice->vendor_id === $transaction->vendor_id, 404);
        abort_unless($invoice->transactions()->whereKey($transaction->id)->exists(), 404);

        $data = $request->validate([
            'invoice_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('vendor_invoices', 'invoice_number')->ignore($invoice->id),
            ],
            'confirm' => ['accepted'],
            'invoice_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'confirm.accepted' => 'Konfirmasi bahwa dokumen invoice resmi vendor telah diterima.',
            'invoice_document.required' => 'Unggah dokumen invoice resmi dari vendor sebelum mengonfirmasi.',
        ]);
        $invoiceDocument = $data['invoice_document'];
        unset($data['invoice_document']);
        if (! $invoiceDocument instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'invoice_document' => 'Unggah dokumen invoice resmi dari vendor sebelum mengonfirmasi.',
            ]);
        }

        $storedDocument = $this->storeInvoiceDocument($invoiceDocument);

        try {
            DB::transaction(function () use ($data, $invoice, $request, $auditTrail, $storedDocument): void {
                $locked = VendorInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === 'cancelled') {
                    throw ValidationException::withMessages([
                        'invoice_number' => 'Invoice yang dibatalkan tidak dapat dikonfirmasi.',
                    ]);
                }

                $before = $locked->only([
                    'invoice_number',
                    'invoice_date',
                    'status',
                    'vendor_confirmation_status',
                ]);

                $locked->update([
                    'invoice_number' => trim($data['invoice_number']),
                    'invoice_date' => $locked->invoice_date?->toDateString() ?? now('Asia/Jakarta')->toDateString(),
                    'status' => 'awaiting_payment',
                    'vendor_confirmation_status' => 'confirmed',
                    'vendor_confirmed_at' => now(),
                    'vendor_confirmed_by' => $request->user()->id,
                ]);
                $this->recordInvoiceDocumentVersion($locked, $storedDocument, $request, $auditTrail);

                $auditTrail->record('vendor_invoice.vendor_confirmed', $locked, [
                    'before' => $before,
                    'after' => $locked->only([
                        'invoice_number',
                        'invoice_date',
                        'status',
                        'vendor_confirmation_status',
                        'vendor_confirmed_at',
                    ]),
                ], 'Dokumen resmi invoice vendor diterima dan dikonfirmasi.', $request->user());
            });
        } catch (\Throwable $exception) {
            Storage::disk('transport_documents')->delete($storedDocument['storage_path']);

            throw $exception;
        }

        return back()->with('status', 'Invoice vendor dikonfirmasi dan siap menunggu persetujuan pembayaran.');
    }

    public function storePayment(Request $request, VendorInvoice $invoice, AuditTrail $auditTrail): RedirectResponse
    {
        $this->normalizeAmountInputs($request, ['amount']);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'status' => ['required', 'in:processing,paid,failed'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'paid_at' => ['exclude_unless:status,paid', 'required', 'date'],
            'evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'administrative_note' => ['nullable', 'string', 'max:2000', 'required_if:status,failed'],
        ], $this->amountValidationMessages());

        $evidencePath = null;
        $evidenceName = null;
        $evidenceHash = null;

        if ($request->hasFile('evidence')) {
            $evidence = $request->file('evidence');
            $evidenceHash = hash_file('sha256', $evidence->getRealPath());

            if ($evidenceHash === false) {
                throw ValidationException::withMessages([
                    'evidence' => 'Berkas bukti tidak dapat diverifikasi. Silakan pilih berkas lain.',
                ]);
            }

            $evidencePath = $evidence->store('vendor-invoice-payments/'.$invoice->id, 'transport_documents');
            $evidenceName = Str::limit(basename($evidence->getClientOriginalName()), 255, '');

            if ($evidencePath === false) {
                throw ValidationException::withMessages([
                    'evidence' => 'Bukti pembayaran tidak berhasil disimpan. Silakan coba kembali.',
                ]);
            }
        }

        try {
            DB::transaction(function () use ($data, $invoice, $request, $auditTrail, $evidencePath, $evidenceName, $evidenceHash): void {
                $locked = VendorInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === 'cancelled' || $locked->total_amount === null) {
                    throw ValidationException::withMessages([
                        'amount' => 'Invoice yang dibatalkan atau belum memiliki total tagihan tidak dapat menerima pembayaran.',
                    ]);
                }

                $reservedCents = $this->sumPaymentCents($locked, ['processing', 'paid']);
                $amountCents = $this->amountToCents((string) $data['amount']);
                $totalCents = $this->amountToCents((string) $locked->total_amount);

                if ($reservedCents + $amountCents > $totalCents) {
                    throw ValidationException::withMessages([
                        'amount' => 'Jumlah pembayaran melebihi sisa tagihan yang belum dibayar atau diproses.',
                    ]);
                }

                $payment = $locked->payments()->create([
                    'amount' => $this->centsToAmount($amountCents),
                    'status' => $data['status'],
                    'payment_reference' => $data['payment_reference'] ?? null,
                    'paid_at' => $data['paid_at'] ?? null,
                    'evidence_path' => $evidencePath,
                    'original_name' => $evidenceName,
                    'evidence_version' => 1,
                    'evidence_sha256' => $evidenceHash,
                    'recorded_by' => $request->user()->id,
                    'administrative_note' => $data['administrative_note'] ?? null,
                ]);

                $auditTrail->record('vendor_invoice.payment_recorded', $payment, [
                    'vendor_invoice_id' => $locked->id,
                    'amount' => $payment->amount,
                    'status' => $payment->status,
                    'paid_at' => $payment->paid_at?->toDateString(),
                    'evidence_version' => $payment->evidence_version,
                    'evidence_sha256' => $payment->evidence_sha256,
                ], $payment->administrative_note, $request->user());
            });
        } catch (\Throwable $exception) {
            if ($evidencePath !== null) {
                Storage::disk('transport_documents')->delete($evidencePath);
            }

            throw $exception;
        }

        return back()->with('status', 'Riwayat pembayaran berhasil dicatat.');
    }

    public function storeXenditPayout(
        Request $request,
        VendorInvoice $invoice,
        AuditTrail $auditTrail,
        XenditPayoutGateway $xendit,
    ): RedirectResponse {
        $this->normalizeAmountInputs($request, ['amount']);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,0', 'max:9999999999999'],
            'bank_account_id' => [
                'required',
                'integer',
                Rule::exists('vendor_bank_accounts', 'id')->where('vendor_id', $invoice->vendor_id),
            ],
            'confirm' => ['accepted'],
        ], [
            'amount.decimal' => 'Jumlah transfer dalam Rupiah harus berupa angka bulat tanpa pecahan.',
            'confirm.accepted' => 'Konfirmasi rekening dan nominal sebelum mengirim instruksi pembayaran.',
        ]);

        if (! $xendit->isReady()) {
            throw ValidationException::withMessages([
                'xendit' => 'Fitur transfer belum siap. Hubungi administrator sistem.',
            ]);
        }

        $payoutDefaults = $xendit->payoutDefaults();

        if ($payoutDefaults === null) {
            throw ValidationException::withMessages([
                'xendit' => 'Kategori transfer belum dikonfigurasi. Hubungi bagian keuangan atau administrator.',
            ]);
        }

        $invoice->loadMissing('vendor');
        if ($invoice->source === 'automatic' && $invoice->vendor_confirmation_status !== 'confirmed') {
            throw ValidationException::withMessages([
                'invoice_number' => 'Invoice otomatis harus dikonfirmasi sebagai tagihan resmi Vendor sebelum transfer diajukan.',
            ]);
        }
        $historyTransaction = $invoice->transactions()
            ->orderBy('transport_transactions.id')
            ->firstOrFail();
        $vendor = $invoice->vendor;
        $bankAccount = $vendor->bankAccounts()
            ->whereKey($data['bank_account_id'])
            ->where('is_active', true)
            ->first();

        if ($bankAccount === null) {
            throw ValidationException::withMessages([
                'bank_account_id' => 'Pilih rekening vendor aktif yang lengkap dan tersedia untuk transfer.',
            ]);
        }

        $accountNumberData = $bankAccount->accountNumberData();

        if ($accountNumberData['status'] === 'unreadable') {
            throw ValidationException::withMessages([
                'bank_account_id' => 'Nomor rekening vendor tidak dapat dibaca. Administrator harus memperbarui rekening sebelum transfer.',
            ]);
        }

        $accountNumber = $accountNumberData['value'];

        if (
            blank($bankAccount->account_holder_name)
            || $accountNumberData['status'] !== 'readable'
            || ! is_string($accountNumber)
            || ! $xendit->supportsIndonesianBank('SWIFT', $bankAccount->bank_code)
        ) {
            throw ValidationException::withMessages([
                'bank_account_id' => 'Pilih rekening vendor aktif yang lengkap dan tersedia untuk transfer.',
            ]);
        }

        if (blank($vendor->address) || blank($vendor->street_line_1)) {
            throw ValidationException::withMessages([
                'xendit' => 'Kota dan alamat jalan penerima vendor harus dilengkapi di master data sebelum transfer.',
            ]);
        }

        $accountLengthError = $xendit->validateIndonesianAccountNumber(
            $bankAccount->bank_code,
            $accountNumber,
        );

        if ($accountLengthError !== null) {
            throw ValidationException::withMessages([
                'bank_account_id' => $accountLengthError,
            ]);
        }

        if (mb_strlen($vendor->name) > 50) {
            throw ValidationException::withMessages([
                'xendit' => 'Nama vendor terlalu panjang untuk diproses sebagai penerima. Minta administrator memperbarui nama vendor.',
            ]);
        }

        $payment = DB::transaction(function () use ($data, $invoice, $request, $auditTrail, $bankAccount, $payoutDefaults, $xendit): VendorInvoicePayment {
            $lockedInvoice = VendorInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $lockedBankAccount = VendorBankAccount::query()
                ->whereKey($bankAccount->id)
                ->where('vendor_id', $lockedInvoice->vendor_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->status === 'cancelled' || $lockedInvoice->total_amount === null) {
                throw ValidationException::withMessages([
                    'amount' => 'Invoice yang dibatalkan atau belum memiliki total tagihan tidak dapat menerima pembayaran.',
                ]);
            }

            if (
                ! $lockedBankAccount->is_active
                || ! $xendit->supportsIndonesianBank('SWIFT', $lockedBankAccount->bank_code)
            ) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Rekening tujuan sudah tidak aktif atau belum tersedia untuk transfer. Pilih rekening lain.',
                ]);
            }

            $lockedAccountNumber = $lockedBankAccount->accountNumberData();

            if ($lockedAccountNumber['status'] === 'unreadable') {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Nomor rekening vendor tidak dapat dibaca. Administrator harus memperbarui rekening sebelum transfer.',
                ]);
            }

            if ($lockedAccountNumber['status'] !== 'readable' || ! is_string($lockedAccountNumber['value'])) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Pilih rekening vendor aktif yang lengkap dan tersedia untuk transfer.',
                ]);
            }

            $lockedAccountLengthError = $xendit->validateIndonesianAccountNumber(
                $lockedBankAccount->bank_code,
                $lockedAccountNumber['value'],
            );

            if ($lockedAccountLengthError !== null) {
                throw ValidationException::withMessages([
                    'bank_account_id' => $lockedAccountLengthError,
                ]);
            }

            if ($lockedInvoice->payments()
                ->where('payment_provider', 'xendit')
                ->where('status', 'processing')
                ->exists()) {
                throw ValidationException::withMessages([
                    'xendit' => 'Masih ada transfer yang diproses untuk invoice ini. Tunggu konfirmasi atau perbarui status sebelum membuat transfer lain.',
                ]);
            }

            $reservedCents = $this->sumPaymentCents($lockedInvoice, ['processing', 'paid']);
            $amountCents = $this->amountToCents((string) $data['amount']);
            $totalCents = $this->amountToCents((string) $lockedInvoice->total_amount);

            if ($reservedCents + $amountCents > $totalCents) {
                throw ValidationException::withMessages([
                    'amount' => 'Jumlah pembayaran melebihi sisa tagihan yang belum dibayar atau diproses.',
                ]);
            }

            $referenceId = 'WST-INV-'.$lockedInvoice->id.'-'.Str::uuid();
            $payment = $lockedInvoice->payments()->create([
                'vendor_bank_account_id' => $lockedBankAccount->id,
                'amount' => $this->centsToAmount($amountCents),
                'status' => 'processing',
                'payment_reference' => $referenceId,
                'payment_provider' => 'xendit',
                'provider_idempotency_key' => (string) Str::uuid(),
                'approval_status' => 'awaiting_approval',
                'provider_status' => 'AWAITING_APPROVAL',
                'provider_source_of_fund' => $payoutDefaults['source_of_fund'],
                'provider_purpose_code' => $payoutDefaults['purpose_code'],
                'recorded_by' => $request->user()->id,
                'administrative_note' => 'Permintaan transfer menunggu persetujuan Supervisor.',
            ]);

            $auditTrail->record('vendor_invoice.xendit_payout_started', $payment, [
                'vendor_invoice_id' => $lockedInvoice->id,
                'amount' => $payment->amount,
                'reference_id' => $referenceId,
                'vendor_bank_account_id' => $lockedBankAccount->id,
                'bank_code' => $lockedBankAccount->bank_code,
                'account_number_last_four' => substr($lockedAccountNumber['value'], -4),
                'source_of_fund' => $payment->provider_source_of_fund,
                'purpose_code' => $payment->provider_purpose_code,
            ], null, $request->user());

            return $payment;
        });

        DB::transaction(function () use ($payment, $auditTrail, $request): void {
            $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $lockedPayment->update([
                'approval_status' => 'awaiting_approval',
                'provider_status' => 'AWAITING_APPROVAL',
                'provider_source_of_fund' => $lockedPayment->provider_source_of_fund,
            ]);
            $auditTrail->record('vendor_invoice.xendit_payout_approval_requested', $lockedPayment, [
                'amount' => $lockedPayment->amount,
                'provider_status' => 'AWAITING_APPROVAL',
                'vendor_bank_account_id' => $lockedPayment->vendor_bank_account_id,
            ], null, $request->user());
        });

        return redirect()
            ->route('transactions.invoices.edit', [$historyTransaction, $invoice])
            ->with('status', 'Permintaan transfer dicatat dan menunggu persetujuan pembayaran dari Supervisor. Instruksi belum dikirim ke Xendit.');
    }

    public function updatePayment(Request $request, VendorInvoice $invoice, VendorInvoicePayment $payment, AuditTrail $auditTrail): RedirectResponse
    {
        abort_unless($payment->vendor_invoice_id === $invoice->id, 404);
        abort_if($payment->payment_provider === 'xendit', 403, 'Status transfer ini diperbarui otomatis dan tidak dapat diubah manual.');

        if ($request->has('amount')) {
            $this->normalizeAmountInputs($request, ['amount']);
        }

        $evidenceRules = $payment->evidence_path === null
            ? ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240']
            : ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'];

        $data = $request->validate([
            'amount' => ['sometimes', 'required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'status' => ['required', 'in:processing,paid,failed'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'paid_at' => ['exclude_unless:status,paid', 'required', 'date'],
            'evidence' => $evidenceRules,
            'administrative_note' => ['nullable', 'string', 'max:2000', 'required_if:status,failed'],
        ], [
            'paid_at.required' => 'Isi tanggal pembayaran aktual jika statusnya sudah dibayar.',
            'evidence.required' => 'Unggah bukti pembayaran untuk melengkapi catatan pembayaran.',
        ]);

        if ($payment->evidence_path !== null && $request->hasFile('evidence')) {
            throw ValidationException::withMessages([
                'evidence' => 'Bukti yang sudah tercatat dipertahankan sebagai riwayat dan tidak dapat ditimpa.',
            ]);
        }

        $evidencePath = $payment->evidence_path;
        $evidenceName = $payment->original_name;
        $evidenceHash = $payment->evidence_sha256;
        $newEvidencePath = null;

        if ($request->hasFile('evidence')) {
            $evidence = $request->file('evidence');
            $evidenceHash = hash_file('sha256', $evidence->getRealPath());

            if ($evidenceHash === false) {
                throw ValidationException::withMessages([
                    'evidence' => 'Berkas bukti tidak dapat diverifikasi. Silakan pilih berkas lain.',
                ]);
            }

            $newEvidencePath = $evidence->store('vendor-invoice-payments/'.$invoice->id, 'transport_documents');
            $evidencePath = $newEvidencePath;
            $evidenceName = Str::limit(basename($evidence->getClientOriginalName()), 255, '');

            if ($newEvidencePath === false) {
                throw ValidationException::withMessages([
                    'evidence' => 'Bukti pembayaran tidak berhasil disimpan. Silakan coba kembali.',
                ]);
            }
        }

        try {
            DB::transaction(function () use ($data, $invoice, $payment, $request, $auditTrail, $evidencePath, $evidenceName, $evidenceHash): void {
                $lockedInvoice = VendorInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if ($lockedPayment->payment_provider === 'xendit') {
                    throw ValidationException::withMessages([
                        'status' => 'Status transfer ini diperbarui otomatis dan tidak dapat diubah manual.',
                    ]);
                }

                if ($lockedPayment->evidence_path !== null && $request->hasFile('evidence')) {
                    throw ValidationException::withMessages([
                        'evidence' => 'Bukti yang sudah tercatat dipertahankan sebagai riwayat dan tidak dapat ditimpa.',
                    ]);
                }

                if ($lockedInvoice->status === 'cancelled' || $lockedInvoice->total_amount === null) {
                    throw ValidationException::withMessages([
                        'amount' => 'Pembayaran pada invoice yang dibatalkan atau belum memiliki total tagihan tidak dapat diubah.',
                    ]);
                }

                $amountCents = $this->amountToCents((string) ($data['amount'] ?? $lockedPayment->amount));
                $totalCents = $this->amountToCents((string) $lockedInvoice->total_amount);
                $reservedCents = $this->sumPaymentCents(
                    $lockedInvoice,
                    ['processing', 'paid'],
                    (int) $lockedPayment->id,
                );

                if ($amountCents > $totalCents
                    || (in_array($data['status'], ['processing', 'paid'], true) && $reservedCents + $amountCents > $totalCents)) {
                    throw ValidationException::withMessages([
                        'amount' => 'Jumlah pembayaran akan melebihi total tagihan yang masih dapat diproses atau dibayar.',
                    ]);
                }

                $before = $lockedPayment->only([
                    'amount',
                    'status',
                    'payment_reference',
                    'paid_at',
                    'evidence_path',
                    'original_name',
                    'evidence_version',
                    'evidence_sha256',
                    'administrative_note',
                ]);
                $currentEvidencePath = $lockedPayment->evidence_path ?? $evidencePath;
                $currentEvidenceName = $lockedPayment->original_name ?? $evidenceName;
                $currentEvidenceHash = $lockedPayment->evidence_sha256 ?? $evidenceHash;
                $lockedPayment->update([
                    'amount' => $this->centsToAmount($amountCents),
                    'status' => $data['status'],
                    'payment_reference' => $data['payment_reference'] ?? null,
                    'paid_at' => $data['status'] === 'paid' ? $data['paid_at'] : null,
                    'evidence_path' => $currentEvidencePath,
                    'original_name' => $currentEvidenceName,
                    'evidence_version' => $lockedPayment->evidence_version ?: 1,
                    'evidence_sha256' => $currentEvidenceHash,
                    'administrative_note' => $data['administrative_note'] ?? null,
                ]);
                $auditTrail->record('vendor_invoice.payment_status_updated', $lockedPayment, [
                    'before' => $before,
                    'after' => $lockedPayment->only([
                        'amount',
                        'status',
                        'payment_reference',
                        'paid_at',
                        'evidence_path',
                        'original_name',
                        'evidence_version',
                        'evidence_sha256',
                        'administrative_note',
                    ]),
                ], $lockedPayment->administrative_note, $request->user());
            });
        } catch (\Throwable $exception) {
            if ($newEvidencePath !== null) {
                Storage::disk('transport_documents')->delete($newEvidencePath);
            }

            throw $exception;
        }

        return back()->with('status', 'Riwayat pembayaran berhasil diperbarui.');
    }

    public function previewEvidence(VendorInvoice $invoice, VendorInvoicePayment $payment): StreamedResponse
    {
        abort_unless($payment->vendor_invoice_id === $invoice->id, 404);
        abort_unless($payment->evidence_path !== null, 404, 'Bukti pembayaran belum tersedia.');
        abort_unless(Storage::disk('transport_documents')->exists($payment->evidence_path), 404, 'Berkas bukti pembayaran tidak ditemukan.');

        return Storage::disk('transport_documents')->response(
            $payment->evidence_path,
            $payment->original_name ?? 'bukti-pembayaran-'.$payment->id,
            ['X-Content-Type-Options' => 'nosniff'],
            'inline',
        );
    }

    public function downloadEvidence(VendorInvoice $invoice, VendorInvoicePayment $payment): StreamedResponse
    {
        abort_unless($payment->vendor_invoice_id === $invoice->id, 404);
        abort_unless($payment->evidence_path !== null, 404, 'Bukti pembayaran belum tersedia.');
        abort_unless(Storage::disk('transport_documents')->exists($payment->evidence_path), 404, 'Berkas bukti pembayaran tidak ditemukan.');

        return Storage::disk('transport_documents')->download(
            $payment->evidence_path,
            $payment->original_name ?? 'bukti-pembayaran-'.$payment->id,
        );
    }

    public function previewInvoiceDocument(VendorInvoice $invoice, VendorInvoiceDocumentVersion $version): StreamedResponse
    {
        abort_unless($version->vendor_invoice_id === $invoice->id, 404);
        abort_unless(Storage::disk('transport_documents')->exists($version->storage_path), 404, 'Dokumen invoice tidak ditemukan.');

        return Storage::disk('transport_documents')->response(
            $version->storage_path,
            $version->original_name,
            [
                'Content-Type' => $version->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    public function downloadInvoiceDocument(VendorInvoice $invoice, VendorInvoiceDocumentVersion $version): StreamedResponse
    {
        abort_unless($version->vendor_invoice_id === $invoice->id, 404);
        abort_unless(Storage::disk('transport_documents')->exists($version->storage_path), 404, 'Dokumen invoice tidak ditemukan.');

        return Storage::disk('transport_documents')->download(
            $version->storage_path,
            $version->original_name,
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function downloadSummary(VendorInvoice $invoice): Response
    {
        $invoice->load([
            'vendor',
            'recorder',
            'transactions.vehicle',
            'transactions.wasteType',
            'payments.recorder',
        ]);
        $invoiceFileName = Str::slug($invoice->invoice_number ?: 'invoice-'.$invoice->id);

        $pdf = Pdf::loadView('petugas_operasional.invoices.summary', [
            'invoice' => $invoice,
            'generatedAt' => now('Asia/Jakarta'),
        ])
            ->setPaper('a4', 'portrait');

        return $pdf->download('rekap-tagihan-'.$invoiceFileName.'.pdf');
    }

    /**
     * @return array{storage_path: string, original_name: string, mime_type: string, file_size: int, sha256: string}
     */
    private function storeInvoiceDocument(UploadedFile $file): array
    {
        $sha256 = hash_file('sha256', $file->getRealPath());

        if ($sha256 === false) {
            throw ValidationException::withMessages([
                'invoice_document' => 'Dokumen invoice tidak dapat diverifikasi. Silakan pilih berkas lain.',
            ]);
        }

        $storagePath = $file->store('vendor-invoices', 'transport_documents');

        if ($storagePath === false) {
            throw ValidationException::withMessages([
                'invoice_document' => 'Dokumen invoice tidak berhasil disimpan. Silakan coba kembali.',
            ]);
        }

        return [
            'storage_path' => $storagePath,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'file_size' => $file->getSize(),
            'sha256' => $sha256,
        ];
    }

    /**
     * @param  array{storage_path: string, original_name: string, mime_type: string, file_size: int, sha256: string}  $document
     */
    private function recordInvoiceDocumentVersion(
        VendorInvoice $invoice,
        array $document,
        Request $request,
        AuditTrail $auditTrail,
    ): VendorInvoiceDocumentVersion {
        $version = ((int) $invoice->documentVersions()->max('version')) + 1;
        $documentVersion = $invoice->documentVersions()->create([
            'version' => $version,
            ...$document,
            'uploaded_by' => $request->user()->id,
        ]);

        $auditTrail->record('vendor_invoice.document_uploaded', $invoice, [
            'document_version' => $documentVersion->version,
            'original_name' => $documentVersion->original_name,
            'sha256' => $documentVersion->sha256,
        ], null, $request->user());

        return $documentVersion;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedInvoiceData(Request $request): array
    {
        $this->normalizeAmountInputs($request, ['allocations', 'service_costs']);

        return $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:100', Rule::unique('vendor_invoices', 'invoice_number')],
            'due_date' => ['nullable', 'date'],
            'invoice_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'transaction_ids' => ['required', 'array', 'min:1'],
            'transaction_ids.*' => ['required', 'integer', 'distinct', 'exists:transport_transactions,id'],
            'vendor_rate_id' => ['nullable', 'integer', 'exists:vendor_rates,id'],
            'allocations' => ['required', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            'service_costs' => ['nullable', 'array'],
            'service_costs.*' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            'administrative_note' => ['nullable', 'string', 'max:2000'],
        ], $this->amountValidationMessages());
    }

    /**
     * @param  list<string>  $fields
     */
    private function normalizeAmountInputs(Request $request, array $fields): void
    {
        $normalized = [];

        foreach ($fields as $field) {
            $value = $request->input($field);

            if (is_array($value)) {
                $normalized[$field] = array_map(
                    fn (mixed $amount): mixed => $this->normalizeAmountValue($amount),
                    $value,
                );

                continue;
            }

            $normalized[$field] = $this->normalizeAmountValue($value);
        }

        $request->merge($normalized);
    }

    private function normalizeAmountValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $amount = preg_replace('/^Rp\s*/i', '', trim($value));
        $amount = preg_replace('/\s+/', '', $amount);

        if ($amount === null || $amount === '') {
            return $value;
        }

        if (preg_match('/^\d+(?:,\d{1,2})$/', $amount) === 1) {
            return str_replace(',', '.', $amount);
        }

        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/', $amount) === 1) {
            return str_replace(',', '.', str_replace('.', '', $amount));
        }

        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $amount) === 1) {
            return str_replace('.', '', $amount);
        }

        return $amount;
    }

    /**
     * @return array<string, string>
     */
    private function amountValidationMessages(): array
    {
        return [
            'amount.numeric' => 'Masukkan jumlah dalam Rupiah, misalnya 1250000 atau 1.250.000.',
            'amount.decimal' => 'Gunakan maksimal 2 angka pecahan, misalnya 1250000,50.',
            'paid_at.required' => 'Isi tanggal pembayaran aktual jika statusnya sudah dibayar.',
            'evidence.required' => 'Unggah bukti pembayaran untuk melengkapi catatan pembayaran.',
            'evidence.file' => 'Pilih file bukti pembayaran yang valid.',
            'evidence.mimes' => 'Bukti harus berupa PDF, JPG, JPEG, PNG, atau WEBP.',
            'evidence.max' => 'Ukuran bukti maksimal 10 MB.',
            'invoice_document.required' => 'Unggah dokumen invoice asli dari vendor.',
            'invoice_document.file' => 'Pilih dokumen invoice yang valid.',
            'invoice_document.mimes' => 'Dokumen invoice harus berupa PDF, JPG, JPEG, PNG, atau WEBP.',
            'invoice_document.max' => 'Ukuran dokumen invoice maksimal 10 MB.',
            'allocations.*.numeric' => 'Masukkan porsi tagihan dalam Rupiah, misalnya 1250000 atau 1.250.000.',
            'allocations.*.decimal' => 'Gunakan maksimal 2 angka pecahan, misalnya 1250000,50.',
            'service_costs.*.numeric' => 'Masukkan biaya layanan dalam Rupiah, misalnya 1250000 atau 1.250.000.',
            'service_costs.*.decimal' => 'Gunakan maksimal 2 angka pecahan, misalnya 1250000,50.',
        ];
    }

    private function hasActiveInvoice(TransportTransaction $transaction): bool
    {
        return $transaction->vendorInvoices()
            ->whereNotIn('vendor_invoices.status', ['cancelled', 'unrecorded'])
            ->exists();
    }

    /**
     * @return array{ready: bool, missing: list<string>}
     */
    private function xenditVendorReadiness(Vendor $vendor, XenditPayoutGateway $xendit): array
    {
        $missing = [];
        $hasReadyBankAccount = $vendor->bankAccounts
            ->contains(function (VendorBankAccount $account) use ($xendit): bool {
                $accountNumber = $account->accountNumberData();

                return $account->is_active
                    && filled($account->account_holder_name)
                    && $accountNumber['status'] === 'readable'
                    && $xendit->supportsIndonesianBank('SWIFT', $account->bank_code);
            });

        if (! $hasReadyBankAccount) {
            $hasUnreadableBankAccount = $vendor->bankAccounts
                ->contains(fn (VendorBankAccount $account): bool => $account->accountNumberData()['status'] === 'unreadable');
            $missing[] = $hasUnreadableBankAccount
                ? 'rekening vendor tidak dapat dibaca dan perlu diperbarui'
                : 'rekening vendor aktif yang tersedia';
        }

        if (blank($vendor->address)) {
            $missing[] = 'kota/kabupaten/desa penerima';
        }

        if (blank($vendor->street_line_1)) {
            $missing[] = 'alamat jalan penerima';
        }

        if (mb_strlen($vendor->name) > 50) {
            $missing[] = 'nama vendor maksimal 50 karakter';
        }

        return [
            'ready' => $missing === [],
            'missing' => $missing,
        ];
    }

    private function amountToCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function centsToAmount(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @param  list<string>  $statuses
     */
    private function sumPaymentCents(VendorInvoice $invoice, array $statuses, ?int $exceptPaymentId = null): int
    {
        $payments = $invoice->payments()->whereIn('status', $statuses);

        if ($exceptPaymentId !== null) {
            $payments->where('id', '!=', $exceptPaymentId);
        }

        return $payments->pluck('amount')
            ->sum(fn (string|int|float $amount): int => $this->amountToCents((string) $amount));
    }
}
