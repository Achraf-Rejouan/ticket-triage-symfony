<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use App\Domain\ValueObject\TicketContent;

/**
 * One row of the evaluation dataset: the ticket and its gold labels.
 */
final readonly class LabeledTicket
{
    public function __construct(
        public string $id,
        public TicketContent $content,
        public Category $category,
        public Priority $priority,
        public Language $language,
    ) {
    }
}
