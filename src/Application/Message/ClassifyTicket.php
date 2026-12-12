<?php

declare(strict_types=1);

namespace App\Application\Message;

/**
 * Asks the worker to classify one stored ticket. It carries only the id so the
 * worker always reads the current state from the database.
 */
final readonly class ClassifyTicket
{
    public function __construct(public string $ticketId)
    {
    }
}
