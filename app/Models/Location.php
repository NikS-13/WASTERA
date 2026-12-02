<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Location extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'location_type',
        'address',
        'latitude',
        'longitude',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeAvailableAsOrigin(Builder $query, ?int $originCompanyId): Builder
    {
        if ($originCompanyId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('is_active', true)
            ->where('company_id', $originCompanyId)
            ->whereNotNull('address')
            ->where('address', '<>', '')
            ->whereIn('location_type', ['asal', 'keduanya'])
            ->whereHas('company', fn (Builder $companyQuery) => $companyQuery
                ->where('id', $originCompanyId)
                ->where('is_active', true));
    }

    public function scopeAvailableAsDestination(Builder $query, ?int $originCompanyId, ?int $destinationCompanyId = null): Builder
    {
        if ($originCompanyId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('is_active', true)
            ->where('company_id', '<>', $originCompanyId)
            ->when($destinationCompanyId !== null, fn (Builder $locationQuery) => $locationQuery
                ->where('company_id', $destinationCompanyId))
            ->whereNotNull('address')
            ->where('address', '<>', '')
            ->whereIn('location_type', ['tujuan', 'keduanya'])
            ->whereHas('company', fn (Builder $companyQuery) => $companyQuery
                ->where('is_active', true));
    }
}
