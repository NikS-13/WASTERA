<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\DB;

class OperationalTonnageSummary
{
    /**
     * @return array<string, array{
     *     actual:float,
     *     document:float,
     *     difference:float,
     *     actual_percent:int,
     *     document_percent:int
     * }>
     */
    public function byWasteCategory(): array
    {
        $records = DB::table('transport_transactions')
            ->join('waste_types', 'waste_types.id', '=', 'transport_transactions.waste_type_id')
            ->leftJoin('weighing_records', function ($join): void {
                $join->on('weighing_records.transport_transaction_id', '=', 'transport_transactions.id')
                    ->where('weighing_records.status', 'current');
            })
            ->where('transport_transactions.status', TransactionStatus::Approved->value)
            ->whereNotNull('weighing_records.net_weight')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('approvals')
                    ->whereColumn('approvals.transport_transaction_id', 'transport_transactions.id')
                    ->whereColumn('approvals.weighing_record_id', 'weighing_records.id')
                    ->where('approvals.decision', 'approved');
            })
            ->select('waste_types.category')
            ->selectRaw('COALESCE(SUM(weighing_records.net_weight), 0) as actual')
            ->selectRaw('COALESCE(SUM(transport_transactions.document_tonnage), 0) as document')
            ->selectRaw('COALESCE(SUM(CASE WHEN transport_transactions.document_tonnage IS NULL THEN 0 ELSE weighing_records.net_weight - transport_transactions.document_tonnage END), 0) as difference')
            ->groupBy('waste_types.category')
            ->get()
            ->keyBy('category');

        $summary = [];

        foreach (['B3', 'Non-B3'] as $category) {
            $record = $records->get($category);
            $summary[$category] = [
                'actual' => (float) ($record->actual ?? 0),
                'document' => (float) ($record->document ?? 0),
                'difference' => (float) ($record->difference ?? 0),
                'actual_percent' => 0,
                'document_percent' => 0,
            ];
        }

        $maximum = 1.0;

        foreach ($summary as $totals) {
            $categoryMaximum = $totals['actual'];

            if ($totals['document'] > $categoryMaximum) {
                $categoryMaximum = $totals['document'];
            }

            if ($categoryMaximum > $maximum) {
                $maximum = $categoryMaximum;
            }
        }

        foreach ($summary as &$totals) {
            $totals['actual_percent'] = (int) round($totals['actual'] / $maximum * 100);
            $totals['document_percent'] = (int) round($totals['document'] / $maximum * 100);
        }

        return $summary;
    }
}
