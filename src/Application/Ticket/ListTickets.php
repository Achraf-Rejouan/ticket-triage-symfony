<?php

declare(strict_types=1);

namespace App\Application\Ticket;

final readonly class ListTickets
{
    public function __construct(private TicketRepository $tickets)
    {
    }

    public function __invoke(TicketFilter $filter): TicketPage
    {
        return new TicketPage(
            $this->tickets->search($filter),
            $this->tickets->count($filter),
        );
    }
}
