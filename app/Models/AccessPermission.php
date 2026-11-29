<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['key', 'label', 'group', 'description', 'is_system', 'is_administrator_only'])]
class AccessPermission extends Model
{
    protected $table = 'permissions';

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_administrator_only' => 'boolean',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AccessRole::class, 'role_has_permissions', 'permission_id', 'role_key', 'id', 'key')
            ->withTimestamps();
    }
}
