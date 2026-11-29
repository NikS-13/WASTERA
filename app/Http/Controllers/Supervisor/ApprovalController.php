<?php

namespace App\Http\Controllers\Supervisor;

use App\Enums\ApprovalDecision;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\WeighingCorrectionRequest;
use App\Services\TransportWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                ->where('status', TransactionStatus::AwaitingApproval)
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

        $workflow->decideApproval(
            $transaction,
            ApprovalDecision::from($data['decision']),
            isset($data['note']) ? trim($data['note']) : null,
            $request->user(),
        );

        return redirect()->route('supervisor.approvals.index')->with('status', 'Keputusan Supervisor dan nilai rekonsiliasi berhasil dicatat.');
    }

    public function decideCorrection(
        Request $request,
        WeighingCorrectionRequest $correction,
        TransportWorkflow $workflow,
    ): RedirectResponse {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'note' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        abort_unless(
            $request->user()->hasPermission($data['decision'] === 'approved' ? 'verification.approve' : 'verification.reject'),
            403,
        );

        $workflow->decideWeighingCorrection(
            $correction,
            $data['decision'] === 'approved',
            trim($data['note']),
            $request->user(),
        );

        return redirect()->route('supervisor.approvals.index')->with('status', 'Keputusan permintaan koreksi berhasil dicatat.');
    }
}
