<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Entity\Classification;
use App\Domain\Entity\Ticket;

/**
 * Shapes entities for the API. Keeping this out of the controllers means the
 * response format changes in one place.
 */
final class TicketPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(Ticket $ticket): array
    {
        return [
            'id' => $ticket->getId(),
            'subject' => $ticket->getSubject(),
            'body' => $ticket->getBody(),
            'status' => $ticket->getStatus()->value,
            'created_at' => $ticket->getCreatedAt()->format(DATE_ATOM),
            'updated_at' => $ticket->getUpdatedAt()->format(DATE_ATOM),
            'classification' => null === $ticket->getClassification()
                ? null
                : self::classificationToArray($ticket->getClassification()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function classificationToArray(Classification $classification): array
    {
        return [
            'category' => $classification->getCategory()->value,
            'priority' => $classification->getPriority()->value,
            'language' => $classification->getLanguage()->value,
            'summary' => $classification->getSummary(),
            'method' => $classification->getMethod()->value,
            'provider' => $classification->getProvider(),
            'model' => $classification->getModel(),
            'attempts' => $classification->getAttempts(),
            'latency_ms' => $classification->getLatencyMs(),
            'prompt_tokens' => $classification->getPromptTokens(),
            'completion_tokens' => $classification->getCompletionTokens(),
            'created_at' => $classification->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
