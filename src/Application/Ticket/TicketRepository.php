<?php

declare(strict_types=1);

namespace App\Application\Ticket;

use App\Domain\Entity\Ticket;

/**
 * Port for ticket persistence. The Application layer does not know that the
 * implementation uses Doctrine.
 */
interface TicketRepository
{
    /**
     * Inserts the ticket immediately.
     *
     * Returns false when another row already uses the same idempotency key.
     * The insert is attempted first on purpose: correctness must not depend on
     * a check-then-insert sequence, which can race.
     */
    public function insert(Ticket $ticket): bool;

    public function find(string $id): ?Ticket;

    public function findByIdempotencyKey(string $idempotencyKey): ?Ticket;

    /**
     * Persists the ticket and, when present, its classification in one flush.
     */
    public function save(Ticket $ticket): void;

    /**
     * @return list<Ticket>
     */
    public function search(TicketFilter $filter): array;

    public function count(TicketFilter $filter): int;
}
