<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportCompanySetting extends Model
{
    protected $fillable = [
        'origin_company_id',
    ];

    public function originCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'origin_company_id');
    }
}
