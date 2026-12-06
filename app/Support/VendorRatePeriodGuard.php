<?php

namespace App\Support;

use App\Models\Vendor;
use App\Models\VendorRate;
use App\Models\WasteType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class VendorRatePeriodGuard
{
    public const OVERLAP_MESSAGE = 'Tarif untuk vendor dan material ini sudah tersedia pada periode tersebut.';

    public static function hasOverlap(
        int $vendorId,
        int $wasteTypeId,
        string $effectiveFrom,
        ?string $effectiveTo,
        ?int $ignoreId = null,
    ): bool {
        return self::overlapQuery($vendorId, $wasteTypeId, $effectiveFrom, $effectiveTo, $ignoreId)->exists();
    }

    public static function assertNoOverlap(
        int $vendorId,
        int $wasteTypeId,
        string $effectiveFrom,
        ?string $effectiveTo,
        ?int $ignoreId = null,
        bool $isActive = true,
    ): void {
        if (! $isActive) {
            return;
        }

        $overlap = self::overlapQuery($vendorId, $wasteTypeId, $effectiveFrom, $effectiveTo, $ignoreId)
            ->lockForUpdate()
            ->first();

        if ($overlap !== null) {
            throw ValidationException::withMessages([
                'effective_from' => self::OVERLAP_MESSAGE,
            ]);
        }
    }

    /**
     * @param  list<int>  $vendorIds
     */
    public static function lockVendors(array $vendorIds): void
    {
        $vendorIds = array_values(array_unique(array_map('intval', $vendorIds)));
        sort($vendorIds);

        $lockedVendorIds = Vendor::query()
            ->whereKey($vendorIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id'])
            ->count();

        if ($lockedVendorIds !== count($vendorIds)) {
            throw ValidationException::withMessages([
                'vendor_id' => 'Vendor tidak ditemukan. Periksa kembali pilihan vendor.',
            ]);
        }
    }

    public static function lockWasteType(int $wasteTypeId, ?int $existingWasteTypeId = null): void
    {
        $wasteType = WasteType::query()
            ->whereKey($wasteTypeId)
            ->lockForUpdate()
            ->first();

        if (
            $wasteType === null
            || (! $wasteType->is_active && (int) $wasteType->getKey() !== $existingWasteTypeId)
        ) {
            throw ValidationException::withMessages([
                'waste_type_id' => 'Pilih material yang masih aktif untuk tarif baru.',
            ]);
        }
    }

    private static function overlapQuery(
        int $vendorId,
        int $wasteTypeId,
        string $effectiveFrom,
        ?string $effectiveTo,
        ?int $ignoreId,
    ): Builder {
        $query = VendorRate::query()
            ->where('vendor_id', $vendorId)
            ->where('waste_type_id', $wasteTypeId)
            ->where('is_active', true)
            ->where(function (Builder $query) use ($effectiveFrom): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $effectiveFrom);
            });

        if ($effectiveTo !== null) {
            $query->whereDate('effective_from', '<=', $effectiveTo);
        }

        if ($ignoreId !== null) {
            $query->where('id', '<>', $ignoreId);
        }

        return $query;
    }
}
