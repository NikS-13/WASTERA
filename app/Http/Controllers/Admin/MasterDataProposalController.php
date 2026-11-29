<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MasterDataProposal;
use App\Services\AuditTrail;
use App\Services\MasterDataProposalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MasterDataProposalController extends Controller
{
    public function index(): View
    {
        $proposals = MasterDataProposal::query()
            ->with('submitter')
            ->when(
                in_array(request()->query('status'), ['pending', 'approved', 'rejected'], true),
                fn ($query) => $query->where('status', request()->query('status')),
            )
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.master-data-proposals.index', [
            'proposals' => $proposals,
            'pendingCount' => MasterDataProposal::query()->where('status', 'pending')->count(),
        ]);
    }

    public function show(MasterDataProposal $proposal): View
    {
        return view('admin.master-data-proposals.show', [
            'proposal' => $proposal->load(['submitter', 'reviewer']),
        ]);
    }

    public function approve(Request $request, MasterDataProposal $proposal, AuditTrail $auditTrail): RedirectResponse
    {
        DB::transaction(function () use ($request, $proposal, $auditTrail): void {
            $record = MasterDataProposal::query()
                ->whereKey($proposal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensurePending($record);
            $decision = $request->validate([
                'decision_reason' => ['nullable', 'string', 'max:2000'],
            ]);

            $record->forceFill([
                'status' => 'approved',
                'reviewed_by' => $request->user()->getKey(),
                'reviewed_at' => now(),
                'decision_reason' => $decision['decision_reason'] ?? null,
            ])->save();

            $auditTrail->record('master_data_proposal.approved', $record, [
                'category' => $record->category,
                'type' => $record->type,
            ], $record->decision_reason, $request->user());
        });

        return back()->with('status', 'Pengajuan disetujui. Lanjutkan dengan memprosesnya ke Master Data.');
    }

    public function reject(Request $request, MasterDataProposal $proposal, AuditTrail $auditTrail): RedirectResponse
    {
        $data = $request->validate([
            'decision_reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $proposal, $auditTrail, $data): void {
            $record = MasterDataProposal::query()
                ->whereKey($proposal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensurePending($record);
            $record->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->getKey(),
                'reviewed_at' => now(),
                'decision_reason' => $data['decision_reason'],
            ])->save();

            $auditTrail->record('master_data_proposal.rejected', $record, [
                'category' => $record->category,
                'type' => $record->type,
            ], $data['decision_reason'], $request->user());
        });

        return back()->with('status', 'Pengajuan ditolak dan alasan telah dicatat.');
    }

    public function process(
        MasterDataProposal $proposal,
        MasterDataProposalService $proposalService,
        Request $request,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        $processed = $proposalService->process($proposal, $request->user(), $auditTrail);

        return back()->with(
            'status',
            'Pengajuan telah diterapkan ke Master Data '.($processed->processed_resource ?? '').'.',
        );
    }

    private function ensurePending(MasterDataProposal $proposal): void
    {
        if ($proposal->status !== 'pending' || $proposal->processed_at !== null) {
            throw ValidationException::withMessages([
                'proposal' => 'Pengajuan ini sudah diputuskan dan tidak dapat diubah kembali.',
            ]);
        }
    }
}
