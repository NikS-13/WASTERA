<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'address',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(TransportTransaction::class);
    }

    public function scopeAvailableForTransport(Builder $query, ?int $originCompanyId): Builder
    {
        if ($originCompanyId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('is_active', true)
            ->where('company_id', $originCompanyId)
            ->whereHas('company', fn (Builder $companyQuery) => $companyQuery
                ->where('is_active', true)
                ->where('id', $originCompanyId));
    }
}
