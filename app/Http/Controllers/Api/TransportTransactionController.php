<?php

namespace App\Http\Controllers\Api;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Operational\TransportTransactionController as WebTransportTransactionController;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\WasteType;
use App\Models\WeighingRecord;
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
        ]);
        $transaction = isset($validated['transaction_id'])
            ? TransportTransaction::query()->findOrFail($validated['transaction_id'])
            : null;
        $options = $transactions->formOptions($transaction);
        $formatLocation = static fn (Location $location): array => [
            'id' => $location->id,
            'company_id' => $location->company_id,
            'company' => $location->company?->name,
            'location_type' => $location->location_type,
            'label' => $location->transportLabel(),
            'warehouse_id' => $location->warehouse_id,
            'warehouse' => $location->warehouse === null ? null : [
                'id' => $location->warehouse->id,
                'name' => $location->warehouse->name,
            ],
        ];

        return response()->json([
            'data' => [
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
        Request $request,
        TransportTransaction $transaction,
        TransportProgressTimeline $timeline,
    ): JsonResponse {
        $transaction->load([...$this->relations(), 'weighingRecords.resultDocuments']);
        $transactionData = $this->transactionData($transaction);
        $canViewWeighingAudit = $request->user()->hasPermission('weighing.access')
            || $request->user()->hasPermission('approvals.access');

        if ($canViewWeighingAudit) {
            $recordIds = $transaction->weighingRecords->modelKeys();
            $transactionData['weighing_audit'] = AuditLog::query()
                ->with('user:id,name,role')
                ->where('subject_type', (new WeighingRecord)->getMorphClass())
                ->whereIn('subject_id', $recordIds)
                ->whereIn('event', [
                    'weighing.value_corrected',
                    'weighing.tare_verified',
                    'weighing.gross_verified',
                ])
                ->latest('id')
                ->get()
                ->map(static fn (AuditLog $log): array => [
                    'event' => $log->event,
                    'actor_id' => $log->user_id,
                    'actor_name' => $log->user?->name,
                    'role' => data_get($log->properties, 'role'),
                    'stage' => data_get($log->properties, 'stage'),
                    'old_value' => data_get($log->properties, 'old_value'),
                    'new_value' => data_get($log->properties, 'new_value'),
                    'reason' => $log->reason,
                    'status_before' => data_get($log->properties, 'status_before'),
                    'status_after' => data_get($log->properties, 'status_after'),
                    'created_at' => $log->created_at?->toISOString(),
                ])
                ->values();
            $transactionData['weighing_documents'] = $transaction->weighingRecords
                ->flatMap(fn ($record) => $record->resultDocuments
                    ->whereIn('snapshot', ['tare', 'gross'])
                    ->map(fn ($document): array => [
                        'record_id' => $record->id,
                        'stage' => $document->stage,
                        'snapshot' => $document->snapshot,
                        'version' => $document->version,
                        'generated_at' => $document->generated_at?->toISOString(),
                        'url' => route('api.v1.transactions.weighings.document', [
                            'transaction' => $transaction,
                            'record' => $record,
                            'stage' => $document->snapshot,
                            'version' => $document->version,
                        ]),
                    ]))
                ->values();
        }

        return response()->json([
            'data' => [
                'transaction' => $transactionData,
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
            'origin:id,name,address,company_id,warehouse_id',
            'origin.company:id,name',
            'origin.warehouse:id,name,company_id',
            'destination:id,name,address,company_id',
            'destination.company:id,name',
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
        $snapshot = $transaction->document_snapshot ?? [];
        $originSnapshot = $snapshot['origin'] ?? [];
        $destinationSnapshot = $snapshot['destination'] ?? [];
        $warehouseSnapshot = $snapshot['warehouse'] ?? null;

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
            'origin' => array_key_exists('name', $originSnapshot)
                ? $originSnapshot['name']
                : $transaction->origin?->name,
            'origin_address' => $originSnapshot['address'] ?? $transaction->origin?->address,
            'origin_company' => $originSnapshot['company_name'] ?? $transaction->origin?->company?->name,
            'destination' => array_key_exists('name', $destinationSnapshot)
                ? $destinationSnapshot['name']
                : $transaction->destination?->name,
            'destination_address' => $destinationSnapshot['address'] ?? $transaction->destination?->address,
            'destination_company' => $destinationSnapshot['company_name'] ?? $transaction->destination?->company?->name,
            'warehouse' => is_array($warehouseSnapshot)
                ? $warehouseSnapshot['name']
                : $transaction->warehouse?->name,
            'document_tonnage' => $transaction->document_tonnage,
            'net_weight' => $transaction->currentWeighing?->net_weight,
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'driver_id' => $transaction->driver_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'warehouse_id' => $transaction->warehouse_id,
            'notes' => $transaction->notes,
            'arrived_at' => $transaction->arrived_at?->toISOString(),
            'arrival_delay_minutes' => $transaction->arrival_delay_minutes,
            'loading_completed_at' => $transaction->loading_completed_at?->toISOString(),
            'weighings' => $transaction->weighingRecords?->map(static fn ($record): array => [
                'id' => $record->id,
                'version' => $record->version,
                'status' => $record->status->value,
                'tare_weight' => $record->tare_weight,
                'gross_weight' => $record->gross_weight,
                'net_weight' => $record->net_weight,
                'tare_weighed_at' => $record->tare_weighed_at?->toISOString(),
                'gross_weighed_at' => $record->gross_weighed_at?->toISOString(),
                'tare_verified_at' => $record->tare_verified_at?->toISOString(),
                'gross_verified_at' => $record->gross_verified_at?->toISOString(),
                'tare_corrected_at' => $record->tare_corrected_at?->toISOString(),
                'gross_corrected_at' => $record->gross_corrected_at?->toISOString(),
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
