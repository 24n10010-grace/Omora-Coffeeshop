<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Void = 'void';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
