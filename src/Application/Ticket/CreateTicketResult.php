<?php

declare(strict_types=1);

namespace App\Application\Ticket;

use App\Domain\Entity\Ticket;

final readonly class CreateTicketResult
{
    private function __construct(
        public Ticket $ticket,
        public bool $replayed,
    ) {
    }

    public static function created(Ticket $ticket): self
    {
        return new self($ticket, false);
    }

    public static function replayed(Ticket $ticket): self
    {
        return new self($ticket, true);
    }
}
