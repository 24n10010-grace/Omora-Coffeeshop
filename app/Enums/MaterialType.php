<?php

namespace App\Enums;

enum MaterialType: string
{
    case Dry = 'DRY';
    case Fresh = 'FRS';
    case Frozen = 'FRZ';
    case Packaging = 'PKG';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
