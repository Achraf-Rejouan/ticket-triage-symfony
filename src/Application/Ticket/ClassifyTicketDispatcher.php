<?php

declare(strict_types=1);

namespace App\Application\Ticket;

/**
 * Port for enqueuing a classification. The use case does not know that the
 * implementation uses Symfony Messenger.
 */
interface ClassifyTicketDispatcher
{
    public function dispatch(string $ticketId): void;
}
