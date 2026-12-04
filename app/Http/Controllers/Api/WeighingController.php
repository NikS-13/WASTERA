<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApprovalDecision;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\WeighingRecord;
use App\Services\AuditTrail;
use App\Services\TransportWorkflow;
use App\Services\WeighingResultDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class WeighingController extends Controller
{
    public function recordTare(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): JsonResponse {
        $data = $request->validate([
            'tare_weight' => ['required', 'numeric', 'min:0', 'decimal:0,3', 'max:99999999999.999'],
        ]);
        $stage = 'tare';
        $data['evidence_path'] = $documents->placeholderPath($transaction->id, (string) Str::uuid(), $stage);

        $record = DB::transaction(function () use ($workflow, $transaction, $data, $request, $stage, $documents, $auditTrail): WeighingRecord {
            $record = $workflow->recordTare($transaction, $data, $request->user());
            $this->persistStageDocument($transaction, $record, $stage, $documents, $auditTrail, $request);

            return $record;
        });

        return response()->json([
            'data' => ['weighing' => $this->weighingData($record->fresh())],
            'message' => 'Tara tersimpan dengan waktu server. Verifikasi hasil Tara sebelum pemuatan.',
        ], 201);
    }

    public function recordGross(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): JsonResponse {
        $data = $request->validate([
            'gross_weight' => ['required', 'numeric', 'min:0', 'decimal:0,3', 'max:99999999999.999'],
        ]);
        $stage = 'gross';
        $data['evidence_path'] = $documents->placeholderPath($transaction->id, (string) Str::uuid(), $stage);

        $record = DB::transaction(function () use ($workflow, $transaction, $data, $request, $stage, $documents, $auditTrail): WeighingRecord {
            $record = $workflow->recordGross($transaction, $data, $request->user());
            $this->persistStageDocument($transaction, $record, $stage, $documents, $auditTrail, $request);

            return $record;
        });

        return response()->json([
            'data' => ['weighing' => $this->weighingData($record->fresh())],
            'message' => 'Bruto tersimpan dengan waktu server. Netto dihitung otomatis dan menunggu verifikasi.',
        ], 201);
    }

    public function verifyTare(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
    ): JsonResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $workflow->verifyTare($transaction, $record, $request->user());

        return response()->json(['message' => 'Hasil Tara berhasil diverifikasi.']);
    }

    public function verifyGross(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
    ): JsonResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $workflow->verifyGross($transaction, $record, $request->user());

        return response()->json(['message' => 'Hasil Bruto dan Netto dikirim kepada Supervisor.']);
    }

    public function correct(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): JsonResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $data = $request->validate([
            'stage' => ['required', Rule::in(['tare', 'gross'])],
            'weight' => ['required', 'numeric', 'min:0', 'decimal:0,3', 'max:99999999999.999'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $record = DB::transaction(function () use ($workflow, $transaction, $record, $data, $request, $documents, $auditTrail): WeighingRecord {
            $record = $workflow->correctWeighing(
                $transaction,
                $record,
                $data['stage'],
                (string) $data['weight'],
                trim($data['reason']),
                $request->user(),
            );
            $this->persistStageDocument($transaction, $record, $data['stage'], $documents, $auditTrail, $request);

            return $record;
        });

        return response()->json([
            'data' => ['weighing' => $this->weighingData($record->fresh())],
            'message' => 'Koreksi disimpan. Waktu penimbangan asli tidak berubah.',
        ]);
    }

    public function decide(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): JsonResponse {
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_map(
                static fn (ApprovalDecision $decision): string => $decision->value,
                ApprovalDecision::cases(),
            ))],
            'note' => ['nullable', 'string', 'max:4000', 'required_if:decision,rejected,revision_required'],
        ]);
        $decision = ApprovalDecision::from($data['decision']);
        $permission = match ($decision) {
            ApprovalDecision::Approved => 'verification.approve',
            ApprovalDecision::Rejected => 'verification.reject',
            ApprovalDecision::RevisionRequired => 'verification.revision',
        };
        abort_unless($request->user()->role->value === 'supervisor' && $request->user()->hasPermission($permission), 403);

        $approval = DB::transaction(function () use ($workflow, $transaction, $decision, $data, $request, $documents, $auditTrail) {
            $approval = $workflow->decideApproval(
                $transaction,
                $decision,
                isset($data['note']) ? trim($data['note']) : null,
                $request->user(),
            );
            $record = WeighingRecord::query()->findOrFail($approval->weighing_record_id);
            $snapshot = 'approval-'.$approval->id;
            $artifact = $documents->persistSnapshot($transaction->fresh(), $record, $snapshot, $approval);
            $auditTrail->record('weighing.result_document_generated', $record, [
                'transaction_number' => $transaction->transaction_number,
                'snapshot' => $snapshot,
                'path' => $artifact['path'],
                'document_version' => $artifact['document_version'],
                'archive_version' => $artifact['archive_version'],
                'fingerprint' => $artifact['fingerprint'],
                'pdf_sha256' => $artifact['pdf_sha256'],
            ], actor: $request->user());

            return $approval;
        });

        return response()->json([
            'data' => ['approval_id' => $approval->id, 'decision' => $approval->decision->value],
            'message' => 'Keputusan Supervisor berhasil dicatat.',
        ]);
    }

    public function resultDocument(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        WeighingResultDocumentService $documents,
    ): Response {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $data = $request->validate([
            'stage' => ['required', Rule::in(['tare', 'gross'])],
            'version' => ['nullable', 'integer', 'min:1'],
            'download' => ['sometimes', 'boolean'],
        ]);
        $pdf = $documents->render($transaction, $record, $data['stage'], isset($data['version']) ? (int) $data['version'] : null);
        $filename = 'dokumen-timbang-'.($data['stage'] === 'tare' ? '1-tara' : '2-bruto').'-'.$transaction->transaction_number.'.pdf';
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function persistStageDocument(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $stage,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
        Request $request,
    ): void {
        DB::transaction(function () use ($transaction, $record, $stage, $documents, $auditTrail, $request): void {
            $artifact = $documents->persistSnapshot($transaction->fresh(), $record->fresh(), $stage);
            DB::table('weighing_records')->where('id', $record->id)->update([
                'evidence_path' => $artifact['path'],
                $stage.'_evidence_path' => $artifact['path'],
            ]);
            $auditTrail->record('weighing.result_document_generated', $record, [
                'transaction_number' => $transaction->transaction_number,
                'snapshot' => $stage,
                'path' => $artifact['path'],
                'document_version' => $artifact['document_version'],
                'archive_version' => $artifact['archive_version'],
                'fingerprint' => $artifact['fingerprint'],
                'pdf_sha256' => $artifact['pdf_sha256'],
            ], actor: $request->user());
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function weighingData(WeighingRecord $record): array
    {
        return [
            'id' => $record->id,
            'version' => $record->version,
            'tare_weight' => $record->tare_weight,
            'gross_weight' => $record->gross_weight,
            'net_weight' => $record->net_weight,
            'tare_weighed_at' => $record->tare_weighed_at?->toISOString(),
            'gross_weighed_at' => $record->gross_weighed_at?->toISOString(),
            'tare_verified_at' => $record->tare_verified_at?->toISOString(),
            'gross_verified_at' => $record->gross_verified_at?->toISOString(),
        ];
    }
}
