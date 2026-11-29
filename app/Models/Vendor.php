<?php

namespace App\Models;

use App\Models\Concerns\ReadsEncryptedAccountNumbers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends Model
{
    use ReadsEncryptedAccountNumbers;

    protected $hidden = [
        'xendit_account_number',
    ];

    protected $fillable = [
        'name',
        'contact_name',
        'email',
        'phone',
        'address',
        'street_line_1',
        'xendit_account_holder_name',
        'xendit_account_number',
        'xendit_routing_type_1',
        'xendit_routing_value_1',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'xendit_account_number' => 'encrypted',
        ];
    }

    /**
     * @return array{value: ?string, status: 'readable'|'missing'|'unreadable'}
     */
    public function xenditAccountNumberData(): array
    {
        return $this->encryptedAccountNumberData('xendit_account_number');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(VendorRate::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(VendorBankAccount::class);
    }
}
