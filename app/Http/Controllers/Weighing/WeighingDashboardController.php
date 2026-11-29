<?php

namespace App\Http\Controllers\Weighing;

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
        $canAccessQueue = $request->user()->hasPermission('weighing.access');

        return view('petugas_timbang.dashboard', [
            'canAccessQueue' => $canAccessQueue,
            'waitingCount' => $canAccessQueue
                ? TransportTransaction::whereIn('status', [
                    TransactionStatus::AwaitingWeighing->value,
                    TransactionStatus::AwaitingGrossWeighing->value,
                ])->count()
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
            'waiting' => $canAccessQueue ? TransportTransaction::with(['vendor', 'vehicle', 'wasteType'])
                ->whereIn('status', [
                    TransactionStatus::AwaitingWeighing->value,
                    TransactionStatus::AwaitingGrossWeighing->value,
                ])
                ->orderBy('scheduled_at')
                ->limit(8)
                ->get() : collect(),
        ]);
    }
}
