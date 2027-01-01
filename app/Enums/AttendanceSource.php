<?php

namespace App\Enums;

enum AttendanceSource: string
{
    case Web = 'web';
    case Manual = 'manual';
    case System = 'system';
}
