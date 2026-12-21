<?php

namespace App\Enums;

enum VpnStockStatus: string
{
    case AVAILABLE = 'available';
    case RESERVED = 'reserved';
    case SOLD = 'sold';
    case DISABLED = 'disabled';
}
