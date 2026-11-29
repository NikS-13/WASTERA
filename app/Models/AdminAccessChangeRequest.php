<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'requested_by',
    'target_user_id',
    'target_role_key',
    'change_type',
    'requested_changes',
    'status',
    'reviewed_by',
    'review_note',
    'reviewed_at',
])]
class AdminAccessChangeRequest extends Model
{
    protected function casts(): array
    {
        return [
            'requested_changes' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function targetRole(): BelongsTo
    {
        return $this->belongsTo(AccessRole::class, 'target_role_key', 'key');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
