<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AdminAccessChangeRequest;
use App\Services\AdminAccessChangeApplier;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminAccessChangeRequestController extends Controller
{
    public function approve(
        Request $request,
        AdminAccessChangeRequest $accessChangeRequest,
        AdminAccessChangeApplier $applier,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        $actor = $request->user()?->fresh();
        abort_unless($actor?->role === Role::Admin && $actor->is_active && $actor->is_primary_admin, 403);

        DB::transaction(function () use ($accessChangeRequest, $applier, $auditTrail, $actor): void {
            $lockedRequest = AdminAccessChangeRequest::query()
                ->whereKey($accessChangeRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== 'pending') {
                throw ValidationException::withMessages([
                    'access_request' => 'Permintaan ini sudah diputuskan.',
                ]);
            }

            $applier->apply($lockedRequest);
            $lockedRequest->update([
                'status' => 'approved',
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
            ]);
            $auditTrail->record('admin.access_change_approved', $lockedRequest, [
                'change_type' => $lockedRequest->change_type,
                'target_user_id' => $lockedRequest->target_user_id,
                'target_role_key' => $lockedRequest->target_role_key,
            ], actor: $actor);
        });

        return back()->with('status', 'Permintaan hak akses disetujui dan diterapkan.');
    }

    public function reject(
        Request $request,
        AdminAccessChangeRequest $accessChangeRequest,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        $actor = $request->user()?->fresh();
        abort_unless($actor?->role === Role::Admin && $actor->is_active && $actor->is_primary_admin, 403);

        DB::transaction(function () use ($accessChangeRequest, $auditTrail, $actor): void {
            $lockedRequest = AdminAccessChangeRequest::query()
                ->whereKey($accessChangeRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== 'pending') {
                throw ValidationException::withMessages([
                    'access_request' => 'Permintaan ini sudah diputuskan.',
                ]);
            }

            $lockedRequest->update([
                'status' => 'rejected',
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
            ]);
            $auditTrail->record('admin.access_change_rejected', $lockedRequest, [
                'change_type' => $lockedRequest->change_type,
                'target_user_id' => $lockedRequest->target_user_id,
                'target_role_key' => $lockedRequest->target_role_key,
            ], actor: $actor);
        });

        return back()->with('status', 'Permintaan hak akses ditolak.');
    }
}
