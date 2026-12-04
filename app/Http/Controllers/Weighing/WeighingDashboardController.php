<?php

namespace App\Http\Controllers\Weighing;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\WeighingRecord;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WeighingDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $canAccessQueue = $request->user()->role === Role::Weighing
            && $request->user()->hasPermission('weighing.access');

        return view('petugas_timbang.dashboard', [
            'canAccessQueue' => $canAccessQueue,
            'waitingCount' => $canAccessQueue
                ? TransportTransaction::whereIn('status', [
                    TransactionStatus::AwaitingWeighing->value,
                    TransactionStatus::AwaitingTareVerification->value,
                    TransactionStatus::AwaitingGrossWeighing->value,
                    TransactionStatus::AwaitingGrossVerification->value,
                    TransactionStatus::SupervisorRejected->value,
                ])->count() + TransportTransaction::query()
                    ->whereIn('status', [
                        TransactionStatus::AwaitingLoading->value,
                        TransactionStatus::AwaitingAdministration->value,
                        TransactionStatus::Completed->value,
                        TransactionStatus::AwaitingApproval->value,
                    ])
                    ->whereHas('currentWeighing', fn ($query) => $query->whereNull('tare_verified_at')
                        ->orWhere(fn ($grossQuery) => $grossQuery->whereNotNull('gross_weight')->whereNull('gross_verified_at')))
                    ->count()
                : 0,
            'myRecords' => $canAccessQueue ? WeighingRecord::with('transaction.vendor', 'transaction.wasteType')
                ->where(function ($query) use ($request): void {
                    $query->where('weighed_by', $request->user()->id)
                        ->orWhere('tare_weighed_by', $request->user()->id)
                        ->orWhere('gross_weighed_by', $request->user()->id);
                })
                ->latest('weighed_at')
                ->limit(8)
                ->get() : collect(),
            'waiting' => $canAccessQueue ? TransportTransaction::with(['vendor', 'vehicle', 'wasteType', 'currentWeighing'])
                ->where(function ($query): void {
                    $query->whereIn('status', [
                        TransactionStatus::AwaitingWeighing->value,
                        TransactionStatus::AwaitingTareVerification->value,
                        TransactionStatus::AwaitingGrossWeighing->value,
                        TransactionStatus::AwaitingGrossVerification->value,
                        TransactionStatus::SupervisorRejected->value,
                    ])->orWhere(function ($legacyQuery): void {
                        $legacyQuery->whereIn('status', [
                            TransactionStatus::AwaitingLoading->value,
                            TransactionStatus::AwaitingAdministration->value,
                            TransactionStatus::Completed->value,
                            TransactionStatus::AwaitingApproval->value,
                        ])->whereHas('currentWeighing', fn ($weighingQuery) => $weighingQuery->whereNull('tare_verified_at')
                            ->orWhere(fn ($grossQuery) => $grossQuery->whereNotNull('gross_weight')->whereNull('gross_verified_at')));
                    });
                })
                ->orderBy('scheduled_at')
                ->limit(8)
                ->get() : collect(),
        ]);
    }
}
