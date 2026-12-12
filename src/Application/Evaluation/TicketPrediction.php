<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;

/**
 * The result for one ticket. A null field means the run produced no valid
 * answer; the scorer counts that as a wrong prediction rather than dropping
 * the ticket.
 */
final readonly class TicketPrediction
{
    public function __construct(
        public LabeledTicket $ticket,
        public ?Category $category,
        public ?Priority $priority,
        public ?Language $language,
        public float $latencyMs,
    ) {
    }

    public function failed(): bool
    {
        return null === $this->category || null === $this->priority || null === $this->language;
    }
}
