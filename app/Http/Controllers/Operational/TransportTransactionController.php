<?php

namespace App\Http\Controllers\Operational;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Location;
use App\Models\TransportCompanySetting;
use App\Models\TransportTransaction;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WasteType;
use App\Services\GeneratedTransportDocumentService;
use App\Services\ImlNumberRegistry;
use App\Services\TransportProgressTimeline;
use App\Services\TransportWorkflow;
use App\Services\XenditPayoutGateway;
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
            'wasteTypes' => WasteType::orderBy('name')->pluck('name', 'id'),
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
    ): View {
        $transaction->load([
            'vendor.bankAccounts',
            'vehicle',
            'driver',
            'wasteType',
            'origin',
            'destination',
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

        return view('workspace.transactions.show', [
            'transaction' => $transaction,
            'progressTimeline' => $timeline->for($transaction),
            'scheduleHistory' => $scheduleHistory,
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
        $originCompanyId = $this->configuredOriginCompany()?->getKey();
        $destinationCompanyId = filter_var(
            $request->input('destination_company_id'),
            FILTER_VALIDATE_INT,
        );
        $destinationCompanyId = $destinationCompanyId === false ? null : $destinationCompanyId;
        $legacyDestinationCompanyId = $transaction?->destination?->company_id;
        $destinationSelectionIsUnchanged = $transaction !== null
            && (string) $request->input('destination_location_id') === (string) $transaction->destination_location_id;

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
                function (string $attribute, mixed $value, Closure $fail) use ($originCompanyId, $transaction): void {
                    if ($transaction !== null && (string) $value === (string) $transaction->origin_location_id) {
                        return;
                    }

                    if ($originCompanyId === null) {
                        $fail('Perusahaan asal utama belum dikonfigurasi atau tidak aktif. Hubungi administrator.');

                        return;
                    }

                    if (! Location::query()->availableAsOrigin($originCompanyId)->whereKey($value)->exists()) {
                        $fail('Pilih lokasi aktif milik perusahaan asal utama dengan peran Asal atau Keduanya.');
                    }
                },
            ],
            'destination_company_id' => [
                $destinationSelectionIsUnchanged ? 'nullable' : 'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use (
                    $originCompanyId,
                    $transaction,
                    $legacyDestinationCompanyId,
                ): void {
                    $isUnchangedLegacyDestination = $transaction !== null
                        && (string) request()->input('destination_location_id') === (string) $transaction->destination_location_id;

                    if (blank($value)) {
                        return;
                    }

                    $companyId = filter_var($value, FILTER_VALIDATE_INT);
                    if ($companyId === false) {
                        return;
                    }

                    $isConfiguredOrigin = $originCompanyId !== null && $companyId === $originCompanyId;
                    $isLegacyCompany = $isUnchangedLegacyDestination
                        && $legacyDestinationCompanyId !== null
                        && $companyId === (int) $legacyDestinationCompanyId;
                    $isActiveCompany = Company::query()
                        ->whereKey($companyId)
                        ->where('is_active', true)
                        ->exists();

                    if ($isConfiguredOrigin || (! $isActiveCompany && ! $isLegacyCompany)) {
                        $fail('Pilih perusahaan tujuan aktif selain perusahaan asal utama.');
                    }
                },
            ],
            'destination_location_id' => [
                'required',
                'different:origin_location_id',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use (

                    $originCompanyId,
                    $destinationCompanyId,
                    $transaction,
                    $legacyDestinationCompanyId,
                ): void {
                    $isUnchangedLegacyDestination = $transaction !== null
                        && (string) $value === (string) $transaction->destination_location_id
                        && ($destinationCompanyId === null
                            || $destinationCompanyId === (int) $legacyDestinationCompanyId);

                    if ($isUnchangedLegacyDestination) {
                        return;
                    }

                    if ($originCompanyId === null) {
                        $fail('Perusahaan asal utama belum dikonfigurasi atau tidak aktif. Hubungi administrator.');

                        return;
                    }

                    if (! Location::query()
                        ->availableAsDestination($originCompanyId, $destinationCompanyId)
                        ->whereKey($value)
                        ->exists()) {
                        $fail('Pilih lokasi aktif dengan peran Tujuan atau Keduanya dari perusahaan tujuan yang dipilih.');
                    }
                },
            ],
            'warehouse_id' => [
                'nullable',
                'integer',
                Rule::exists('warehouses', 'id')->where(function (QueryBuilder $query) use ($originCompanyId, $transaction): void {
                    $query->whereIn('id', Warehouse::query()->availableForTransport($originCompanyId)->select('id'));

                    if ($transaction !== null && $transaction->warehouse_id !== null) {
                        $query->orWhere('id', $transaction->warehouse_id);
                    }
                }),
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
        unset($data['destination_company_id']);
        $data['scheduled_at'] = $data['scheduled_at'];
        $data['iml_number'] = trim($data['iml_number']);
        $data['notes'] = isset($data['notes']) ? trim($data['notes']) : null;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function formOptions(?TransportTransaction $transaction = null, ?int $destinationCompanyId = null): array
    {
        $originCompany = $this->configuredOriginCompany();
        $originCompanyId = $originCompany?->getKey();
        $transaction?->loadMissing(['origin.company', 'destination.company']);
        $legacyOriginLocationId = $transaction?->origin_location_id;
        $legacyDestinationLocationId = $transaction?->destination_location_id;
        $legacyDestinationCompanyId = $transaction?->destination?->company_id;

        $originLocations = Location::query()
            ->availableAsOrigin($originCompanyId)
            ->when($legacyOriginLocationId, fn (Builder $query) => $query->orWhereKey($legacyOriginLocationId))
            ->with('company')
            ->orderBy('name')
            ->get();
        $allDestinationLocations = Location::query()
            ->availableAsDestination($originCompanyId)
            ->when($legacyDestinationLocationId, fn (Builder $query) => $query->orWhere(function (Builder $legacyQuery) use ($legacyDestinationLocationId, $destinationCompanyId): void {
                $legacyQuery->whereKey($legacyDestinationLocationId)
                    ->when($destinationCompanyId !== null, fn (Builder $query) => $query
                        ->where('company_id', $destinationCompanyId));
            }))
            ->with('company')
            ->orderBy('name')
            ->get();
        $destinationLocations = $allDestinationLocations
            ->when($destinationCompanyId !== null, fn ($locations) => $locations
                ->filter(fn (Location $location): bool => (int) $location->company_id === $destinationCompanyId))
            ->values();
        $destinationCompanies = Company::query()
            ->where('is_active', true)
            ->when($originCompanyId === null, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($originCompanyId !== null, fn (Builder $query) => $query->where('id', '<>', $originCompanyId))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);
        if ($legacyDestinationCompanyId !== null && ! $destinationCompanies->contains('id', $legacyDestinationCompanyId)) {
            $legacyDestinationCompany = Company::query()->find($legacyDestinationCompanyId);
            if ($legacyDestinationCompany !== null) {
                $destinationCompanies->push($legacyDestinationCompany);
            }
        }

        return [
            'originCompany' => $originCompany,
            'originCompanyConfigurationMessage' => $originCompany === null
                ? 'Perusahaan asal utama belum dikonfigurasi atau tidak aktif. Hubungi administrator.'
                : null,
            'destinationCompanies' => $destinationCompanies,
            'destinationCompanyId' => $destinationCompanyId ?? $legacyDestinationCompanyId,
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
            'locations' => $originLocations->concat($allDestinationLocations)->unique('id')->values(),
            'originLocations' => $originLocations,
            'destinationLocations' => $destinationLocations,
            'allDestinationLocations' => $allDestinationLocations,
            'warehouses' => Warehouse::query()
                ->availableForTransport($originCompanyId)
                ->when($transaction?->warehouse_id, fn (Builder $query, int $warehouseId) => $query->orWhereKey($warehouseId))
                ->with('company')
                ->orderBy('name')
                ->get(),
        ];
    }

    private function configuredOriginCompany(): ?Company
    {
        $originCompany = TransportCompanySetting::query()
            ->with('originCompany')
            ->first()
            ?->originCompany;

        return $originCompany?->is_active ? $originCompany : null;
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
