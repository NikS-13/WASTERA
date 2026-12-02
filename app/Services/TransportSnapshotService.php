<?php

namespace App\Services;

use App\Models\TransportTransaction;

class TransportSnapshotService
{
    /**
     * @return array{
     *     vendor:array{name:?string},
     *     vehicle:array{plate_number:?string,vehicle_type:?string},
     *     driver:array{name:?string,phone:?string}|null,
     *     waste_type:array{name:?string,category:?string},
     *     origin:array{company_name:?string,name:?string,address:?string},
     *     destination:array{company_name:?string,name:?string,address:?string},
     *     warehouse:array{company_name:?string,name:?string,address:?string}|null
     * }
     */
    public function capture(TransportTransaction $transaction): array
    {
        $transaction->load([
            'vendor',
            'vehicle',
            'driver',
            'wasteType',
            'origin.company',
            'destination.company',
            'warehouse.company',
        ]);

        return [
            'vendor' => [
                'name' => $transaction->vendor?->name,
            ],
            'vehicle' => [
                'plate_number' => $transaction->vehicle?->plate_number,
                'vehicle_type' => $transaction->vehicle?->vehicle_type,
            ],
            'driver' => $transaction->driver === null ? null : [
                'name' => $transaction->driver->name,
                'phone' => $transaction->driver->phone,
            ],
            'waste_type' => [
                'name' => $transaction->wasteType?->name,
                'category' => $transaction->wasteType?->category,
            ],
            'origin' => [
                'company_name' => $transaction->origin?->company?->name,
                'name' => $transaction->warehouse === null && filled($transaction->origin?->name)
                    ? $transaction->origin?->name
                    : null,
                'address' => $transaction->origin?->address,
            ],
            'destination' => [
                'company_name' => $transaction->destination?->company?->name,
                'name' => null,
                'address' => $transaction->destination?->address,
            ],
            'warehouse' => $transaction->warehouse === null ? null : [
                'company_name' => $transaction->warehouse->company?->name,
                'name' => $transaction->warehouse->name,
                'address' => $transaction->warehouse->address,
            ],
        ];
    }

    /**
     * @return array{
     *     vendor:array{name:?string},
     *     vehicle:array{plate_number:?string,vehicle_type:?string},
     *     driver:array{name:?string,phone:?string}|null,
     *     waste_type:array{name:?string,category:?string},
     *     origin:array{company_name:?string,name:?string,address:?string},
     *     destination:array{company_name:?string,name:?string,address:?string},
     *     warehouse:array{company_name:?string,name:?string,address:?string}|null
     * }
     */
    public function resolve(TransportTransaction $transaction): array
    {
        $snapshot = $transaction->document_snapshot;

        if (is_array($snapshot)
            && isset($snapshot['vendor'], $snapshot['vehicle'], $snapshot['waste_type'], $snapshot['origin'], $snapshot['destination'])) {
            return $snapshot;
        }

        return $this->capture($transaction);
    }
}
