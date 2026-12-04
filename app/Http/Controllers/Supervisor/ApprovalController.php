<?php

namespace App\Http\Controllers\Supervisor;

use App\Enums\ApprovalDecision;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\WeighingCorrectionRequest;
use App\Models\WeighingRecord;
use App\Services\AuditTrail;
use App\Services\TransportWorkflow;
use App\Services\WeighingResultDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function index(): View
    {
        return view('supervisor.queue', [
            'transactions' => TransportTransaction::with([
                'vendor',
                'vehicle',
                'wasteType',
                'currentWeighing.weigher',
                'latestDocuments',
            ])
                ->whereIn('status', [
                    TransactionStatus::AwaitingApproval,
                    TransactionStatus::ReverificationRequired,
                ])
                ->orderBy('scheduled_at')
                ->paginate(20),
            'corrections' => WeighingCorrectionRequest::with(['transaction.vendor', 'weighingRecord', 'requester'])
                ->where('status', 'pending')
                ->latest()
                ->paginate(15, ['*'], 'corrections_page'),
        ]);
    }

    public function decide(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_map(
                static fn (ApprovalDecision $decision): string => $decision->value,
                ApprovalDecision::cases(),
            ))],
            'note' => ['nullable', 'string', 'max:4000', 'required_if:decision,rejected,revision_required'],
        ]);
        $permission = match (ApprovalDecision::from($data['decision'])) {
            ApprovalDecision::Approved => 'verification.approve',
            ApprovalDecision::Rejected => 'verification.reject',
            ApprovalDecision::RevisionRequired => 'verification.revision',
        };
        abort_unless($request->user()->hasPermission($permission), 403);

        DB::transaction(function () use ($workflow, $transaction, $data, $request, $documents, $auditTrail): void {
            $approval = $workflow->decideApproval(
                $transaction,
                ApprovalDecision::from($data['decision']),
                isset($data['note']) ? trim($data['note']) : null,
                $request->user(),
                requireWeighingVerification: true,
            );
            $record = WeighingRecord::findOrFail($approval->weighing_record_id);
            $stageArtifacts = $documents->persistStageSnapshots(
                $transaction->fresh(),
                $record,
                ['tare', 'gross'],
            );
            foreach ($stageArtifacts as $stage => $stageArtifact) {
                $auditTrail->record('weighing.result_document_generated', $record, [
                    'transaction_number' => $transaction->transaction_number,
                    'snapshot' => $stage,
                    'path' => $stageArtifact['path'],
                    'document_version' => $stageArtifact['document_version'],
                    'archive_version' => $stageArtifact['archive_version'],
                    'fingerprint' => $stageArtifact['fingerprint'],
                    'pdf_sha256' => $stageArtifact['pdf_sha256'],
                ], actor: $request->user());
            }

            $snapshot = 'approval-'.$approval->id;
            $artifact = $documents->persistSnapshot(
                $transaction->fresh(),
                $record,
                $snapshot,
                $approval,
            );
            $auditTrail->record('weighing.result_document_generated', $record, [
                'transaction_number' => $transaction->transaction_number,
                'snapshot' => $snapshot,
                'path' => $artifact['path'],
                'document_version' => $artifact['document_version'],
                'fingerprint' => $artifact['fingerprint'],
                'pdf_sha256' => $artifact['pdf_sha256'],
            ], actor: $request->user());
        });

        return redirect()->route('supervisor.approvals.index')->with('status', 'Keputusan Supervisor dan nilai rekonsiliasi berhasil dicatat.');
    }

    public function decideCorrection(
        Request $request,
        WeighingCorrectionRequest $correction,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'note' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        abort_unless(
            $request->user()->hasPermission($data['decision'] === 'approved' ? 'verification.approve' : 'verification.reject'),
            403,
        );

        DB::transaction(function () use ($workflow, $correction, $data, $request, $documents, $auditTrail): void {
            $workflow->decideWeighingCorrection(
                $correction,
                $data['decision'] === 'approved',
                trim($data['note']),
                $request->user(),
            );

            if ($data['decision'] !== 'approved') {
                return;
            }

            $correction = $correction->fresh();
            $transaction = TransportTransaction::findOrFail($correction->transport_transaction_id);
            $record = WeighingRecord::findOrFail($correction->weighing_record_id);
            $snapshot = 'correction-'.$correction->id;
            $artifact = $documents->persistSnapshot(
                $transaction,
                $record,
                $snapshot,
                correction: $correction,
            );
            $auditTrail->record('weighing.result_document_generated', $record, [
                'transaction_number' => $transaction->transaction_number,
                'snapshot' => $snapshot,
                'path' => $artifact['path'],
                'document_version' => $artifact['document_version'],
                'fingerprint' => $artifact['fingerprint'],
                'pdf_sha256' => $artifact['pdf_sha256'],
            ], actor: $request->user());
        });

        return redirect()->route('supervisor.approvals.index')->with('status', 'Keputusan permintaan koreksi berhasil dicatat.');
    }
}
