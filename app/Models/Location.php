<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Location extends Model
{
    protected $fillable = [
        'company_id',
        'warehouse_id',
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

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function transportLabel(): string
    {
        $companyName = $this->company?->name;
        $placeName = $this->location_type === 'asal'
            ? ($this->warehouse?->name ?: $this->name)
            : null;

        if (blank($placeName)) {
            return $companyName ?? '';
        }

        return filled($companyName)
            ? $companyName.' — '.$placeName
            : $placeName;
    }

    public function scopeAvailableAsOrigin(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereIn('location_type', ['asal', 'keduanya'])
            ->whereHas('company', fn (Builder $companyQuery) => $companyQuery
                ->where('is_active', true));
    }

    public function scopeAvailableAsDestination(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereIn('location_type', ['tujuan', 'keduanya'])
            ->whereHas('company', fn (Builder $companyQuery) => $companyQuery
                ->where('is_active', true));
    }
}
