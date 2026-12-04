<?php

namespace App\Enums;

enum UnitEcer: string
{
    case Gram = 'G';
    case Milliliter = 'ML';
    case Piece = 'PC';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
