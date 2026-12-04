<?php

namespace App\Enums;

enum UserRole: string
{
    case Owner = 'owner';
    case Supervisor = 'supervisor';
    case Staff = 'staff';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
