<?php

namespace App\Enums;

enum ShiftType: string
{
    case Pagi = 'pagi';
    case Siang = 'siang';
    case Malam = 'malam';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
