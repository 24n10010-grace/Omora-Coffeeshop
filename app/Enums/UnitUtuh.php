<?php

namespace App\Enums;

enum UnitUtuh: string
{
    case Pouch = 'POC';
    case Pack = 'PAC';
    case Box = 'BOX';
    case Carton = 'CAR';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
