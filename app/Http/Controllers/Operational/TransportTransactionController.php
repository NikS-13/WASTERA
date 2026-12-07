<?php

namespace App\Http\Controllers\Operational;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\TransportTransaction;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Models\WasteType;
use App\Models\WeighingRecord;
use App\Services\GeneratedTransportDocumentService;
use App\Services\ImlNumberRegistry;
use App\Services\TransportProgressTimeline;
use App\Services\TransportWorkflow;
use App\Services\XenditPayoutGateway;
use App\Support\VendorRateCalculator;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransportTransactionController extends Controller
{
    public function index(Request $request, ImlNumberRegistry $imlNumberRegistry): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(array_keys(TransactionStatus::options()))],
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')],
            'waste_type_id' => ['nullable', 'integer', Rule::exists('waste_types', 'id')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $transactions = $this->filteredTransactions($filters)
            ->latest('scheduled_at')
            ->paginate(20)
            ->withQueryString();

        return view('workspace.transactions.index', [
            'transactions' => $transactions,
            'statuses' => TransactionStatus::options(),
            'vendors' => Vendor::orderBy('name')->pluck('name', 'id'),
            'wasteTypeFilters' => WasteType::orderBy('name')->pluck('name', 'id'),
            'createTransaction' => new TransportTransaction([
                'scheduled_at' => now('Asia/Jakarta')->addDay()->startOfHour(),
            ]),
            'nextImlNumber' => $imlNumberRegistry->nextSuggestion(),
            ...$this->formOptions(),
            'editFormOptions' => $transactions->getCollection()
                ->filter(fn (TransportTransaction $transaction): bool => $transaction->isEditableByOperational())
                ->mapWithKeys(fn (TransportTransaction $transaction): array => [
                    $transaction->getKey() => $this->formOptions($transaction),
                ]),
        ]);
    }

    public function create(ImlNumberRegistry $imlNumberRegistry): View
    {
        return view('petugas_operasional.transactions.form', [
            'transaction' => new TransportTransaction([
                'scheduled_at' => now('Asia/Jakarta')->addDay()->startOfHour(),
            ]),
            'nextImlNumber' => $imlNumberRegistry->nextSuggestion(),
            ...$this->formOptions(),
        ]);
    }

    public function checkImlAvailability(Request $request, ImlNumberRegistry $imlNumberRegistry): JsonResponse
    {
        $data = $request->validate([
            'number' => $this->imlNumberFormatRules(),
        ], $this->imlNumberValidationMessages('number'));
        $available = ! $imlNumberRegistry->isReserved($data['number']);

        return response()->json([
            'available' => $available,
            'message' => $available ? 'Nomor IML tersedia.' : 'Nomor IML sudah digunakan.',
        ]);
    }

    public function suggestNextImlNumber(ImlNumberRegistry $imlNumberRegistry): JsonResponse
    {
        return response()
            ->json(['suggestion' => $imlNumberRegistry->nextSuggestion()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(
        Request $request,
        TransportWorkflow $workflow,
        GeneratedTransportDocumentService $generatedDocuments,
    ): RedirectResponse {
        $data = $request->validate(
            $this->transactionValidationRules($request),
            $this->imlNumberValidationMessages(),
        );
        $transaction = $workflow->createTransaction($this->normalizeTransactionData($data), $request->user());
        $generationFailures = $generatedDocuments->generateForTransaction($transaction);

        return redirect()->route('transactions.show', $transaction)
            ->with('status', 'Jadwal pengangkutan berhasil dibuat.')
            ->with('document_generation_failures', $generationFailures);
    }

    public function show(
        Request $request,
        TransportTransaction $transaction,
        TransportProgressTimeline $timeline,
        XenditPayoutGateway $payoutGateway,
        GeneratedTransportDocumentService $generatedDocuments,
        VendorRateCalculator $vendorRateCalculator,
    ): View {
        $transaction->load([
            'vendor.bankAccounts',
            'vehicle',
            'driver',
            'wasteType',
            'origin.company',
            'destination.company',
            'warehouse',
            'creator',
            'imlRecorder',
            'arrivalRecorder',
            'loadingCompleter',
            'completer',
            'currentWeighing.weigher',
            'currentWeighing.tareWeigher',
            'currentWeighing.grossWeigher',
            'currentWeighing.correctionRequests.requester',
            'weighingRecords.weigher',
            'weighingRecords.tareWeigher',
            'weighingRecords.grossWeigher',
            'weighingRecords.evidenceVersions.uploader',
            'weighingRecords.resultDocuments.generator',
            'documents.uploader',
            'documents.archiver',
            'latestDocuments.uploader',
            'latestDocuments.archiver',
            'documents.verifier',
            'approvals.approver',
            'correctionRequests.requester',
            'correctionRequests.decider',
            'invoices.recorder',
            'vendorInvoices.vendor',
            'vendorInvoices.recorder',
            'vendorInvoices.payments.recorder',
            'vendorInvoices.payments.vendorBankAccount',
        ]);
        $vendorInvoiceTariffCalculations = $transaction->vendorInvoices
            ->mapWithKeys(function (VendorInvoice $invoice) use ($vendorRateCalculator): array {
                if (is_numeric($invoice->pivot->tariff_calculated_amount)) {
                    [$whole, $fraction] = array_pad(
                        explode('.', (string) $invoice->pivot->tariff_calculated_amount, 2),
                        2,
                        '',
                    );

                    return [$invoice->id => ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0')];
                }

                if (is_numeric($invoice->pivot->tariff_rate) && is_numeric($invoice->pivot->net_weight)) {
                    return [$invoice->id => $vendorRateCalculator->calculateCents(
                        (string) $invoice->pivot->net_weight,
                        (string) $invoice->pivot->tariff_rate,
                    )];
                }

                return [];
            });
        $scheduleHistory = AuditLog::query()
            ->with('user')
            ->where('subject_type', $transaction->getMorphClass())
            ->where('subject_id', $transaction->getKey())
            ->where('event', 'transport.updated')
            ->latest('id')
            ->get()
            ->filter(fn (AuditLog $event): bool => data_get($event->properties, 'before.scheduled_at')
                !== data_get($event->properties, 'after.scheduled_at'))
            ->values();
        $weighingAuditHistory = collect();
        if ($request->user()->hasPermission('weighing.access') || $request->user()->hasPermission('approvals.access')) {
            $weighingAuditHistory = AuditLog::query()
                ->with('user')
                ->where('subject_type', (new WeighingRecord)->getMorphClass())
                ->whereIn('subject_id', $transaction->weighingRecords->modelKeys())
                ->whereIn('event', [
                    'weighing.tare_recorded',
                    'weighing.gross_recorded',
                    'weighing.value_corrected',
                    'weighing.tare_verified',
                    'weighing.gross_verified',
                ])
                ->latest('id')
                ->get();
        }

        return view('workspace.transactions.show', [
            'transaction' => $transaction,
            'vendorInvoiceTariffCalculations' => $vendorInvoiceTariffCalculations,
            'progressTimeline' => $timeline->for($transaction),
            'scheduleHistory' => $scheduleHistory,
            'weighingAuditHistory' => $weighingAuditHistory,
            'vendorBankOptions' => $payoutGateway->indonesiaBankOptions(),
            'generatedDocuments' => [
                'iml' => $generatedDocuments->exists($transaction, 'iml'),
                'surat-jalan' => $generatedDocuments->exists($transaction, 'surat-jalan'),
            ],
            'hasWaybill' => $generatedDocuments->exists($transaction, 'surat-jalan')
                || $transaction->latestDocuments->contains(
                    fn ($document): bool => mb_strtolower(trim($document->document_type)) === 'surat jalan',
                ),
        ]);
    }

    public function edit(TransportTransaction $transaction, ImlNumberRegistry $imlNumberRegistry): View
    {
        abort_unless($transaction->isEditableByOperational(), 403);

        return view('petugas_operasional.transactions.form', [
            'transaction' => $transaction,
            'nextImlNumber' => $imlNumberRegistry->nextSuggestion(),
            ...$this->formOptions($transaction),
        ]);
    }

    public function update(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
        GeneratedTransportDocumentService $generatedDocuments,
    ): RedirectResponse {
        $data = $request->validate(
            $this->transactionValidationRules($request, $transaction),
            $this->imlNumberValidationMessages(),
        );
        $updated = $workflow->updateTransaction($transaction, $this->normalizeTransactionData($data), $request->user());
        $generationFailures = $generatedDocuments->generateForTransaction($updated);

        return redirect()->route('transactions.show', $transaction)
            ->with('status', 'Data jadwal pengangkutan berhasil diperbarui.')
            ->with('document_generation_failures', $generationFailures);
    }

    public function regenerateDocument(
        TransportTransaction $transaction,
        string $type,
        GeneratedTransportDocumentService $generatedDocuments,
    ): RedirectResponse {
        abort_unless(in_array($type, ['iml', 'surat-jalan'], true), 404);
        abort_if(
            in_array($transaction->status, [TransactionStatus::Cancelled, TransactionStatus::Rejected], true),
            409,
            'Dokumen transaksi yang dibatalkan atau ditolak tidak dapat dibuat ulang.',
        );

        if (! $generatedDocuments->regenerate($transaction, $type)) {
            return back()->withErrors([
                'generated_document' => 'PDF belum berhasil dibuat. Periksa penyimpanan lalu coba kembali.',
            ]);
        }

        return back()->with('status', 'PDF '.($type === 'iml' ? 'IML' : 'Surat Jalan').' berhasil dibuat ulang.');
    }

    public function markInTransit(TransportTransaction $transaction, Request $request, TransportWorkflow $workflow): RedirectResponse
    {
        $workflow->markInTransit($transaction, $request->user());

        return back()->with('status', 'Pengangkutan ditandai sedang dalam perjalanan.');
    }

    public function sendToWeighing(TransportTransaction $transaction, Request $request, TransportWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'arrived_at' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);
        $workflow->sendToWeighing($transaction, $request->user(), $data['arrived_at']);

        return back()->with('status', 'Transaksi dikirim ke antrean penimbangan.');
    }

    public function markLoadingComplete(TransportTransaction $transaction, Request $request, TransportWorkflow $workflow): RedirectResponse
    {
        $workflow->markLoadingComplete($transaction, $request->user());

        return back()->with('status', 'Pemuatan limbah ditandai selesai. Transaksi masuk ke antrean penimbangan Bruto.');
    }

    public function submitForApproval(TransportTransaction $transaction, Request $request, TransportWorkflow $workflow): RedirectResponse
    {
        $workflow->submitForApproval($transaction, $request->user());

        return back()->with('status', 'Sinyal pemantauan dicatat untuk Supervisor; status transaksi tidak berubah dan persetujuan tidak diperlukan.');
    }

    public function cancel(Request $request, TransportTransaction $transaction, TransportWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $workflow->cancelTransaction($transaction, $data['reason'], $request->user());

        return back()->with('status', 'Pengangkutan dibatalkan dan alasannya dicatat.');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<TransportTransaction>
     */
    public function filteredTransactions(array $filters): Builder
    {
        return TransportTransaction::query()
            ->with([
                'vendor',
                'vehicle',
                'driver',
                'wasteType',
                'origin',
                'destination',
                'warehouse',
                'currentWeighing',
                'vendorInvoices.payments',
                'invoices',
            ])
            ->when($filters['q'] ?? null, function (Builder $query, string $term): void {
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('transaction_number', 'like', '%'.$term.'%')
                        ->orWhereHas('vendor', fn (Builder $vendor) => $vendor->where('name', 'like', '%'.$term.'%'));
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, int $vendorId) => $query->where('vendor_id', $vendorId))
            ->when($filters['waste_type_id'] ?? null, fn (Builder $query, int $wasteTypeId) => $query->where('waste_type_id', $wasteTypeId))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->where(
                'scheduled_at',
                '>=',
                Carbon::parse($date, 'Asia/Jakarta')->startOfDay()->utc()->toDateTimeString(),
            ))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->where(
                'scheduled_at',
                '<',
                Carbon::parse($date, 'Asia/Jakarta')->addDay()->startOfDay()->utc()->toDateTimeString(),
            ));
    }

    /**
     * @return array<string, mixed>
     */
    public function transactionValidationRules(Request $request, ?TransportTransaction $transaction = null): array
    {
        return [
            'iml_number' => [
                ...$this->imlNumberFormatRules(),
                function (string $attribute, mixed $value, Closure $fail) use ($transaction): void {
                    if (! \is_string($value) || preg_match('/\A[0-9]{8}\z/', $value) !== 1) {
                        return;
                    }

                    if ($transaction !== null && $value === $transaction->iml_number) {
                        return;
                    }

                    if (DB::table('iml_number_reservations')->where('iml_number', $value)->exists()
                        || DB::table('transport_transactions')->where('iml_number', $value)->exists()) {
                        $fail('Nomor IML sudah digunakan.');
                    }
                },
            ],
            'scheduled_at' => [
                'bail',
                'required',
                'date',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $scheduledDate = Carbon::parse($value, 'Asia/Jakarta')
                        ->timezone('Asia/Jakarta')
                        ->toDateString();

                    if ($scheduledDate < Carbon::today('Asia/Jakarta')->toDateString()) {
                        $fail('Jadwal pengangkutan tidak boleh menggunakan tanggal lampau.');
                    }
                },
            ],
            'vendor_id' => [
                'required',
                'integer',
                Rule::exists('vendors', 'id')->where(function (QueryBuilder $query) use ($transaction): void {
                    $query->where('is_active', true);

                    if ($transaction !== null) {
                        $query->orWhere('id', $transaction->vendor_id);
                    }
                }),
            ],
            'vehicle_id' => [
                'required',
                'integer',
                Rule::exists('vehicles', 'id')->where(function (QueryBuilder $query) use ($request, $transaction): void {
                    $query->where(function (QueryBuilder $query) use ($request): void {
                        $query->where('is_active', true)
                            ->where('vendor_id', $request->input('vendor_id'));
                    });

                    if ($transaction !== null && (string) $request->input('vendor_id') === (string) $transaction->vendor_id) {
                        $query->orWhere('id', $transaction->vehicle_id);
                    }
                }),
            ],
            'driver_id' => [
                'required',
                'integer',
                Rule::exists('drivers', 'id')->where(function (QueryBuilder $query) use ($request, $transaction): void {
                    $query->where('is_active', true)
                        ->where('vendor_id', $request->input('vendor_id'));

                    if ($transaction !== null
                        && $transaction->driver_id !== null
                        && (string) $request->input('vendor_id') === (string) $transaction->vendor_id) {
                        $query->orWhere('id', $transaction->driver_id);
                    }
                }),
            ],
            'waste_type_id' => [
                'required',
                'integer',
                Rule::exists('waste_types', 'id')->where(function (QueryBuilder $query) use ($transaction): void {
                    $query->where('is_active', true);

                    if ($transaction !== null) {
                        $query->orWhere('id', $transaction->waste_type_id);
                    }
                }),
            ],
            'origin_location_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($transaction): void {
                    if ($transaction !== null && (string) $value === (string) $transaction->origin_location_id) {
                        return;
                    }

                    $origin = Location::query()
                        ->availableAsOrigin()
                        ->with('warehouse')
                        ->whereKey($value)
                        ->first();

                    if ($origin === null) {
                        $fail('Pilih lokasi asal aktif yang memiliki perusahaan aktif dan peran Asal.');

                        return;
                    }

                    if ($origin->warehouse !== null
                        && (! $origin->warehouse->is_active
                            || (int) $origin->warehouse->company_id !== (int) $origin->company_id)) {
                        $fail('Gudang yang terhubung ke lokasi asal tidak aktif atau bukan milik perusahaan tersebut. Perbarui data lokasi terlebih dahulu.');
                    }
                },
            ],
            'destination_location_id' => [
                'required',
                'different:origin_location_id',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($transaction): void {
                    if ($transaction !== null && (string) $value === (string) $transaction->destination_location_id) {
                        return;
                    }

                    if (! Location::query()->availableAsDestination()->whereKey($value)->exists()) {
                        $fail('Pilih lokasi tujuan aktif yang memiliki perusahaan aktif dan peran Tujuan.');
                    }
                },
            ],
            'document_tonnage' => ['nullable', 'numeric', 'min:0', 'decimal:0,3', 'max:99999999999.999'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'schedule_change_reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function imlNumberValidationMessages(string $attribute = 'iml_number'): array
    {
        return [
            $attribute.'.required' => 'Nomor IML wajib diisi.',
            $attribute.'.string' => 'Nomor IML hanya boleh berisi angka 0-9.',
            $attribute.'.size' => 'Nomor IML harus tepat 8 digit.',
            $attribute.'.regex' => 'Nomor IML hanya boleh berisi angka 0-9.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalizeTransactionData(array $data): array
    {
        unset($data['destination_company_id'], $data['warehouse_id']);
        $data['scheduled_at'] = $data['scheduled_at'];
        $data['iml_number'] = trim($data['iml_number']);
        $data['notes'] = isset($data['notes']) ? trim($data['notes']) : null;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function formOptions(?TransportTransaction $transaction = null): array
    {
        $transaction?->loadMissing(['origin.company', 'origin.warehouse.company', 'destination.company']);
        $legacyOriginLocationId = $transaction?->origin_location_id;
        $legacyDestinationLocationId = $transaction?->destination_location_id;

        $originLocations = Location::query()
            ->where(function (Builder $query) use ($legacyOriginLocationId): void {
                $query->availableAsOrigin();

                if ($legacyOriginLocationId !== null) {
                    $query->orWhereKey($legacyOriginLocationId);
                }
            })
            ->with(['company', 'warehouse.company'])
            ->orderBy('company_id')
            ->orderBy('id')
            ->get()
            ->sortBy(static fn (Location $location): string => $location->transportLabel())
            ->values();
        $destinationLocations = Location::query()
            ->where(function (Builder $query) use ($legacyDestinationLocationId): void {
                $query->availableAsDestination();

                if ($legacyDestinationLocationId !== null) {
                    $query->orWhereKey($legacyDestinationLocationId);
                }
            })
            ->with('company')
            ->orderBy('company_id')
            ->orderBy('id')
            ->get()
            ->sortBy(static fn (Location $location): string => $location->transportLabel())
            ->values();

        return [
            'vendorOptions' => Vendor::where('is_active', true)
                ->when($transaction, fn (Builder $query) => $query->orWhereKey($transaction->vendor_id))
                ->orderBy('name')
                ->get(),
            'vehicles' => Vehicle::where('is_active', true)
                ->when($transaction, fn (Builder $query) => $query->orWhereKey($transaction->vehicle_id))
                ->with('vendor')
                ->orderBy('plate_number')
                ->get(),
            'drivers' => Driver::where('is_active', true)
                ->when($transaction?->driver_id, fn (Builder $query, int $driverId) => $query->orWhereKey($driverId))
                ->with('vendor')
                ->orderBy('name')
                ->get(),
            'wasteTypes' => WasteType::where('is_active', true)
                ->when($transaction, fn (Builder $query) => $query->orWhereKey($transaction->waste_type_id))
                ->orderBy('name')
                ->get(),
            'locations' => $originLocations->concat($destinationLocations)->unique('id')->values(),
            'originLocations' => $originLocations,
            'destinationLocations' => $destinationLocations,
        ];
    }

    /**
     * @return list<string|Closure>
     */
    private function imlNumberFormatRules(): array
    {
        return [
            'bail',
            'required',
            'string',
            'size:8',
            'regex:/\A[0-9]{8}\z/',
        ];
    }
}
