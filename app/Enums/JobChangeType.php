<?php

namespace App\Enums;

enum JobChangeType: string
{
    case Hire = 'hire';
    case Promotion = 'promotion';
    case Demotion = 'demotion';
    case Transfer = 'transfer';
    case Mutation = 'mutation';
    case Resignation = 'resignation';
}
