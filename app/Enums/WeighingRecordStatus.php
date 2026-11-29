<?php

namespace App\Enums;

enum WeighingRecordStatus: string
{
    case Current = 'current';
    case Superseded = 'superseded';
}
