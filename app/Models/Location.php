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

    public function scopeAvailableAsOrigin(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereNotNull('company_id')
            ->whereNotNull('address')
            ->where('address', '<>', '')
            ->whereIn('location_type', ['asal', 'keduanya'])
            ->whereHas('company', fn (Builder $companyQuery) => $companyQuery
                ->where('is_active', true)
                ->pindoDeli());
    }

    public function scopeAvailableAsDestination(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereNotNull('company_id')
            ->whereNotNull('address')
            ->where('address', '<>', '')
            ->whereIn('location_type', ['tujuan', 'keduanya'])
            ->whereHas('company', fn (Builder $companyQuery) => $companyQuery
                ->where('is_active', true)
                ->whereNotIn('id', Company::query()->pindoDeli()->select('id')));
    }
}
