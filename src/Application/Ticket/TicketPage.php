<?php

declare(strict_types=1);

namespace App\Application\Ticket;

use App\Domain\Entity\Ticket;

final readonly class TicketPage
{
    /**
     * @param list<Ticket> $items
     */
    public function __construct(
        public array $items,
        public int $total,
    ) {
    }
}
