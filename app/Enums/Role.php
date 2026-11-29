<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Operational = 'operasional';
    case Weighing = 'timbang';
    case Supervisor = 'supervisor';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Operational => 'Petugas Operasional',
            self::Weighing => 'Petugas Timbang',
            self::Supervisor => 'Supervisor',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
