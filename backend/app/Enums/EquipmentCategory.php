<?php

namespace App\Enums;

enum EquipmentCategory: string
{
    case Surfboard = 'surfboard';
    case Skimboard = 'skimboard';
    case Mask = 'mask';
    case Snorkel = 'snorkel';
    case Fins = 'fins';
    case LifeJacket = 'life_jacket';
    case Other = 'other';
}
