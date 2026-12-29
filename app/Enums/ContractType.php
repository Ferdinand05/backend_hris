<?php

namespace App\Enums;

enum ContractType: string
{
    case Pkwt = 'pkwt';
    case Pkwtt = 'pkwtt';
    case Probation = 'probation';
    case Internship = 'internship';

    public function employmentStatus(): string
    {
        return match ($this) {
            self::Pkwt => 'contract',
            self::Pkwtt => 'permanent',
            self::Probation => 'probation',
            self::Internship => 'internship',
        };
    }

    public function requiresEndDate(): bool
    {
        return $this === self::Pkwt;
    }
}
