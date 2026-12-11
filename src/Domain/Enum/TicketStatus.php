<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum TicketStatus: string
{
    case Pending = 'PENDING';
    case Classified = 'CLASSIFIED';
    case Fallback = 'FALLBACK';
    case Failed = 'FAILED';
}
