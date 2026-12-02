<?php

namespace App\Http\Controllers\Api;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Operational\TransportTransactionController as WebTransportTransactionController;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Location;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WasteType;
use App\Services\GeneratedTransportDocumentService;
use App\Services\TransportProgressTimeline;
use App\Services\TransportWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class TransportTransactionController extends Controller
{
    public function index(Request $request, WebTransportTransactionController $transactions): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(array_keys(TransactionStatus::options()))],
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')],
            'waste_type_id' => ['nullable', 'integer', Rule::exists('waste_types', 'id')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $paginator = $transactions->filteredTransactions($filters)
            ->latest('scheduled_at')
            ->paginate(20);

        return response()->json([
            'data' => [
                'transactions' => $paginator->getCollection()
                    ->load($this->relations())
                    ->map(fn (TransportTransaction $transaction): array => $this->transactionData($transaction))
                    ->values(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function options(
        Request $request,
        WebTransportTransactionController $transactions,
    ): JsonResponse {
        $validated = $request->validate([
            'transaction_id' => ['nullable', 'integer', Rule::exists('transport_transactions', 'id')],
            'destination_company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->where('is_active', true)],
        ]);
        $transaction = isset($validated['transaction_id'])
            ? TransportTransaction::query()->findOrFail($validated['transaction_id'])
            : null;
        $transaction?->loadMissing('destination.company');
        $options = $transactions->formOptions(
            $transaction,
            isset($validated['destination_company_id'])
                ? (int) $validated['destination_company_id']
                : ($transaction?->destination?->company_id ?? 0),
        );
        $formatLocation = static fn (Location $location): array => [
            'id' => $location->id,
            'name' => $location->name,
            'company_id' => $location->company_id,
            'company' => $location->company?->name,
            'address' => $location->address,
            'location_type' => $location->location_type,
            'label' => $location->name.' · '.$location->company?->name,
        ];

        return response()->json([
            'data' => [
                'origin_company' => $options['originCompany'] === null
                    ? null
                    : [
                        'id' => $options['originCompany']->id,
                        'name' => $options['originCompany']->name,
                    ],
                'configuration_message' => $options['originCompanyConfigurationMessage'],
                'destination_companies' => $options['destinationCompanies']
                    ->map(static fn (Company $company): array => [
                        'id' => $company->id,
                        'name' => $company->name,
                        'label' => $company->name.($company->is_active ? '' : ' · riwayat'),
                    ])
                    ->values(),
                'vendors' => $options['vendorOptions']->map(static fn (Vendor $vendor): array => [
                    'id' => $vendor->id,
                    'name' => $vendor->name,
                ])->values(),
                'vehicles' => $options['vehicles']->map(static fn (Vehicle $vehicle): array => [
                    'id' => $vehicle->id,
                    'vendor_id' => $vehicle->vendor_id,
                    'plate_number' => $vehicle->plate_number,
                    'vehicle_type' => $vehicle->vehicle_type,
                    'label' => ($vehicle->vehicle_type ?: 'Kendaraan').' · '.$vehicle->plate_number,
                ])->values(),
                'drivers' => $options['drivers']->map(static fn (Driver $driver): array => [
                    'id' => $driver->id,
                    'vendor_id' => $driver->vendor_id,
                    'name' => $driver->name,
                    'phone' => $driver->phone,
                    'label' => $driver->name.' · '.$driver->phone,
                ])->values(),
                'waste_types' => $options['wasteTypes']->map(static fn (WasteType $wasteType): array => [
                    'id' => $wasteType->id,
                    'name' => $wasteType->name,
                    'category' => $wasteType->category,
                    'label' => $wasteType->name.' · '.$wasteType->category,
                ])->values(),
                'locations' => $options['locations']->map($formatLocation)->values(),
                'origin_locations' => $options['originLocations']->map($formatLocation)->values(),
                'destination_locations' => $options['destinationLocations']->map($formatLocation)->values(),
                'warehouses' => $options['warehouses']->map(static fn (Warehouse $warehouse): array => [
                    'id' => $warehouse->id,
                    'name' => $warehouse->name,
                    'company' => $warehouse->company?->name,
                    'address' => $warehouse->address,
                    'label' => $warehouse->name.' · '.$warehouse->company?->name,
                ])->values(),
            ],
        ]);
    }

    public function store(
        Request $request,
        WebTransportTransactionController $transactions,
        TransportWorkflow $workflow,
        GeneratedTransportDocumentService $generatedDocuments,
    ): JsonResponse {
        $data = $request->validate(
            $transactions->transactionValidationRules($request),
            $transactions->imlNumberValidationMessages(),
        );
        $transaction = $workflow->createTransaction(
            $transactions->normalizeTransactionData($data),
            $request->user(),
        );
        $generationFailures = $generatedDocuments->generateForTransaction($transaction);

        return response()->json([
            'data' => ['transaction' => $this->transactionData($transaction->load($this->relations()))],
            'message' => 'Jadwal pengangkutan berhasil dibuat.',
            'document_generation_failures' => $generationFailures,
        ], 201);
    }

    public function show(
        TransportTransaction $transaction,
        TransportProgressTimeline $timeline,
    ): JsonResponse {
        $transaction->load($this->relations());

        return response()->json([
            'data' => [
                'transaction' => $this->transactionData($transaction),
                'timeline' => $timeline->for($transaction),
            ],
        ]);
    }

    public function update(
        Request $request,
        TransportTransaction $transaction,
        WebTransportTransactionController $transactions,
        TransportWorkflow $workflow,
        GeneratedTransportDocumentService $generatedDocuments,
    ): JsonResponse {
        $data = $request->validate(
            $transactions->transactionValidationRules($request, $transaction),
            $transactions->imlNumberValidationMessages(),
        );
        $transaction = $workflow->updateTransaction(
            $transaction,
            $transactions->normalizeTransactionData($data),
            $request->user(),
        );
        $generationFailures = $generatedDocuments->generateForTransaction($transaction);
        $transaction->load($this->relations());

        return response()->json([
            'data' => ['transaction' => $this->transactionData($transaction)],
            'message' => 'Data jadwal pengangkutan berhasil diperbarui.',
            'document_generation_failures' => $generationFailures,
        ]);
    }

    public function markInTransit(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
    ): JsonResponse {
        $workflow->markInTransit($transaction, $request->user());

        return $this->statusResponse($transaction, 'Pengangkutan ditandai sedang dalam perjalanan.');
    }

    public function sendToWeighing(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
    ): JsonResponse {
        $data = $request->validate([
            'arrived_at' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);
        $workflow->sendToWeighing($transaction, $request->user(), $data['arrived_at']);

        return $this->statusResponse($transaction, 'Transaksi dikirim ke antrean penimbangan.');
    }

    public function markLoadingComplete(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
    ): JsonResponse {
        $workflow->markLoadingComplete($transaction, $request->user());

        return $this->statusResponse($transaction, 'Pemuatan limbah ditandai selesai.');
    }

    public function submitForMonitoring(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
    ): JsonResponse {
        $workflow->submitForApproval($transaction, $request->user());

        return $this->statusResponse(
            $transaction,
            'Sinyal pemantauan dicatat; status transaksi tidak berubah dan persetujuan tidak diperlukan.',
        );
    }

    public function cancel(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
    ): JsonResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $workflow->cancelTransaction($transaction, $data['reason'], $request->user());

        return $this->statusResponse($transaction, 'Pengangkutan dibatalkan.');
    }

    private function statusResponse(TransportTransaction $transaction, string $message): JsonResponse
    {
        $transaction->refresh()->load($this->relations());

        return response()->json([
            'data' => ['transaction' => $this->transactionData($transaction)],
            'message' => $message,
        ]);
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'vendor:id,name',
            'vehicle:id,plate_number,vehicle_type',
            'driver:id,name,phone',
            'wasteType:id,name,category',
            'origin:id,name',
            'destination:id,name',
            'warehouse:id,name,company_id',
            'currentWeighing',
            'weighingRecords',
            'documents',
            'latestDocuments',
            'approvals',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transactionData(TransportTransaction $transaction): array
    {
        return [
            'id' => $transaction->getKey(),
            'transaction_number' => $transaction->transaction_number,
            'iml_number' => $transaction->iml_number,
            'status' => $transaction->status->value,
            'scheduled_at' => $transaction->scheduled_at?->toISOString(),
            'vendor' => $transaction->vendor?->name,
            'vehicle' => $transaction->vehicle?->plate_number,
            'waste_type' => $transaction->wasteType?->name,
            'waste_category' => $transaction->wasteType?->category,
            'origin' => $transaction->origin?->name,
            'destination' => $transaction->destination?->name,
            'document_tonnage' => $transaction->document_tonnage,
            'net_weight' => $transaction->currentWeighing?->net_weight,
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'driver_id' => $transaction->driver_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'destination_company_id' => $transaction->destination?->company_id,
            'warehouse_id' => $transaction->warehouse_id,
            'notes' => $transaction->notes,
            'arrived_at' => $transaction->arrived_at?->toISOString(),
            'arrival_delay_minutes' => $transaction->arrival_delay_minutes,
            'loading_completed_at' => $transaction->loading_completed_at?->toISOString(),
            'weighings' => $transaction->weighingRecords?->map(static fn ($record): array => [
                'version' => $record->version,
                'status' => $record->status->value,
                'tare_weight' => $record->tare_weight,
                'gross_weight' => $record->gross_weight,
                'net_weight' => $record->net_weight,
                'tare_weighed_at' => $record->tare_weighed_at?->toISOString(),
                'gross_weighed_at' => $record->gross_weighed_at?->toISOString(),
            ])->values(),
            'documents' => $this->documentHistory($transaction),
            'approvals' => $transaction->approvals?->map(static fn ($approval): array => [
                'decision' => $approval->decision->value,
                'notes' => $approval->note,
                'created_at' => $approval->created_at?->toISOString(),
            ])->values(),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function documentHistory(TransportTransaction $transaction): Collection
    {
        $latestDocumentIds = $transaction->latestDocuments?->modelKeys() ?? [];
        $versions = [];

        return $transaction->documents
            ->sortBy('id')
            ->map(static function (TransportDocument $document) use (&$versions, $latestDocumentIds): array {
                $type = mb_strtolower(trim($document->document_type));
                $versions[$type] = ($versions[$type] ?? 0) + 1;

                return [
                    'id' => $document->getKey(),
                    'document_type' => $document->document_type,
                    'original_filename' => $document->original_name,
                    'version' => $versions[$type],
                    'verification_status' => $document->verification_status,
                    'verification_note' => $document->verification_note,
                    'verified_at' => $document->verified_at?->toISOString(),
                    'archived_at' => $document->archived_at?->toISOString(),
                    'is_latest' => in_array($document->getKey(), $latestDocumentIds, true),
                ];
            })
            ->values();
    }
}
