<?php

declare(strict_types=1);

namespace App\Application\Message;

use App\Application\Classification\Classifier;
use App\Application\Ticket\TicketRepository;
use App\Domain\Entity\Classification;
use App\Domain\Enum\TicketStatus;
use App\Domain\ValueObject\TicketContent;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * The worker entry point. The retry count is injected by RetryCountMiddleware
 * from the Messenger RedeliveryStamp, so the pipeline knows whether the
 * transport has already used its retry budget.
 */
#[AsMessageHandler]
final readonly class ClassifyTicketHandler
{
    public function __construct(
        private TicketRepository $tickets,
        private Classifier $classifier,
    ) {
    }

    public function __invoke(ClassifyTicket $message, int $retryCount = 0): void
    {
        $ticket = $this->tickets->find($message->ticketId);

        // A redelivered message for a ticket that another delivery already
        // classified is acknowledged without doing the work twice.
        if (null === $ticket || TicketStatus::Pending !== $ticket->getStatus()) {
            return;
        }

        $outcome = $this->classifier->classify(
            TicketContent::fromStored($ticket->getSubject(), $ticket->getBody()),
            $retryCount,
        );

        // The constructor attaches the classification to the ticket.
        new Classification(
            $ticket,
            $outcome->result->category,
            $outcome->result->priority,
            $outcome->result->language,
            $outcome->result->summary,
            $outcome->method,
            $outcome->attempts,
            $outcome->provider,
            $outcome->model,
            $outcome->latencyMs,
            $outcome->promptTokens,
            $outcome->completionTokens,
        );

        $ticket->markClassified($outcome->method);
        $this->tickets->save($ticket);
    }
}
