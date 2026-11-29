<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditTrail
{
    /**
     * @param array<string, mixed>|null $properties
     */
    public function record(
        string $event,
        ?Model $subject = null,
        ?array $properties = null,
        ?string $reason = null,
        ?User $actor = null,
    ): AuditLog {
        return AuditLog::create([
            'user_id' => $actor?->getKey() ?? Auth::id(),
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties,
            'reason' => $reason,
        ]);
    }
}
