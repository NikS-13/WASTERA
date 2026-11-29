<?php

namespace App\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;

trait ReadsEncryptedAccountNumbers
{
    /**
     * @return array{value: ?string, status: 'readable'|'missing'|'unreadable'}
     */
    protected function encryptedAccountNumberData(string $attribute): array
    {
        $rawValue = $this->getAttributes()[$attribute] ?? null;

        if ($rawValue === null || $rawValue === '') {
            return ['value' => null, 'status' => 'missing'];
        }

        if (! is_string($rawValue)) {
            return ['value' => null, 'status' => 'unreadable'];
        }

        try {
            $value = $this->getAttribute($attribute);
        } catch (DecryptException) {
            return ['value' => null, 'status' => 'unreadable'];
        }

        if (! is_string($value)) {
            return ['value' => null, 'status' => 'unreadable'];
        }

        if ($value === '') {
            return ['value' => null, 'status' => 'missing'];
        }

        return ['value' => $value, 'status' => 'readable'];
    }
}
