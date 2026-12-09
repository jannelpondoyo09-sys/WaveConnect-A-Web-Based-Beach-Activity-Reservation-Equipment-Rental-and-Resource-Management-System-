<?php

namespace App\Enums;

enum EquipmentStockStatus: string
{
    case Available = 'available';
    case LowStock = 'low_stock';
    case OutOfStock = 'out_of_stock';
    case UnderMaintenance = 'under_maintenance';
}
