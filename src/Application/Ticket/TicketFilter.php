<?php

declare(strict_types=1);

namespace App\Application\Ticket;

use App\Domain\Enum\Category;
use App\Domain\Enum\Priority;
use App\Domain\Enum\TicketStatus;

final readonly class TicketFilter
{
    public function __construct(
        public ?TicketStatus $status = null,
        public ?Category $category = null,
        public ?Priority $priority = null,
        public int $page = 1,
        public int $perPage = 20,
    ) {
    }
}
