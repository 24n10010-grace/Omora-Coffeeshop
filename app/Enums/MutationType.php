<?php

namespace App\Enums;

enum MutationType: string
{
    case BeginStock = 'begin_stock';
    case Receive = 'receive';
    case TransferIn = 'trf_in';
    case TransferOut = 'trf_out';
    case Waste = 'waste';
    case Usage = 'usage';
    case OpnameAdj = 'opname_adj';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
