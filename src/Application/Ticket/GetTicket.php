<?php

declare(strict_types=1);

namespace App\Application\Ticket;

use App\Domain\Entity\Ticket;

final readonly class GetTicket
{
    public function __construct(private TicketRepository $tickets)
    {
    }

    public function __invoke(string $id): ?Ticket
    {
        return $this->tickets->find($id);
    }
}
