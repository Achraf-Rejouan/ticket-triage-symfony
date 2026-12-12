<?php

declare(strict_types=1);

namespace App\Infrastructure\Messenger;

use App\Application\Message\ClassifyTicket;
use App\Application\Ticket\ClassifyTicketDispatcher;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerClassifyTicketDispatcher implements ClassifyTicketDispatcher
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function dispatch(string $ticketId): void
    {
        $this->bus->dispatch(new ClassifyTicket($ticketId));
    }
}
