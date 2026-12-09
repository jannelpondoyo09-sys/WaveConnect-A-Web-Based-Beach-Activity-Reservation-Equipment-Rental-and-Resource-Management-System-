<?php

namespace App\Enums;

enum EquipmentCondition: string
{
    case Good = 'good';
    case Fair = 'fair';
    case Damaged = 'damaged';
    case UnderMaintenance = 'under_maintenance';
}
