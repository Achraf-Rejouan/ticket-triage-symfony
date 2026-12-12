<?php

declare(strict_types=1);

namespace App\Infrastructure\Messenger;

use App\Application\Message\ClassifyTicket;
use App\Application\Ticket\TicketRepository;
use App\Domain\Enum\TicketStatus;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

/**
 * A message that fails for good (the pipeline itself failed, not just the
 * LLM) is about to go to the failure transport; the ticket must not stay
 * PENDING forever.
 */
final readonly class MarkTicketFailedListener
{
    public function __construct(private TicketRepository $tickets)
    {
    }

    #[AsEventListener(event: WorkerMessageFailedEvent::class, priority: 0)]
    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        if ($event->willRetry()) {
            return;
        }

        $message = $event->getEnvelope()->getMessage();

        if (!$message instanceof ClassifyTicket) {
            return;
        }

        $ticket = $this->tickets->find($message->ticketId);

        if (null === $ticket || TicketStatus::Pending !== $ticket->getStatus()) {
            return;
        }

        $ticket->markFailed();
        $this->tickets->save($ticket);
    }
}
