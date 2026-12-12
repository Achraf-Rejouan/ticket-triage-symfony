<?php

declare(strict_types=1);

namespace App\Application\Ticket;

use App\Domain\Entity\Ticket;
use App\Domain\ValueObject\TicketContent;

final readonly class CreateTicket
{
    public function __construct(
        private TicketRepository $tickets,
        private ClassifyTicketDispatcher $dispatcher,
    ) {
    }

    /**
     * @throws IdempotencyConflict when the key is already used by another payload
     */
    public function __invoke(TicketContent $content, string $idempotencyKey): CreateTicketResult
    {
        $ticket = new Ticket($idempotencyKey, $content);

        if ($this->tickets->insert($ticket)) {
            $this->dispatcher->dispatch($ticket->getId());

            return CreateTicketResult::created($ticket);
        }

        // The insert lost the race against a concurrent request: the unique
        // constraint did its job, so read the row that won.
        $existing = $this->tickets->findByIdempotencyKey($idempotencyKey);

        if (null === $existing) {
            throw new \RuntimeException('The ticket could not be inserted and no existing ticket was found.');
        }

        if (!hash_equals($existing->getPayloadHash(), $content->hash())) {
            throw new IdempotencyConflict('This Idempotency-Key was already used with a different payload.');
        }

        return CreateTicketResult::replayed($existing);
    }
}
