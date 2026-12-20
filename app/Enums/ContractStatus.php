<?php

namespace App\Enums;

enum ContractStatus: string
{
    case Draft = 'draft';
    case PendingClient = 'pending_client';
    case Completed = 'completed';
}
