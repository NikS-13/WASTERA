<?php

namespace App\Models;

use App\Models\Concerns\ReadsEncryptedAccountNumbers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VendorBankAccount extends Model
{
    use ReadsEncryptedAccountNumbers;

    protected $hidden = [
        'account_number',
    ];

    protected $fillable = [
        'vendor_id',
        'account_holder_name',
        'account_number',
        'bank_code',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'account_number' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return array{value: ?string, status: 'readable'|'missing'|'unreadable'}
     */
    public function accountNumberData(): array
    {
        return $this->encryptedAccountNumberData('account_number');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(VendorInvoicePayment::class);
    }
}
