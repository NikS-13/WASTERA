<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vehicle extends Model
{
    protected $fillable = [
        'vendor_id',
        'plate_number',
        'vehicle_type',
        'capacity',
        'capacity_unit',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
