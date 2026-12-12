<?php

declare(strict_types=1);

namespace App\Application\Classification;

use App\Domain\ValueObject\TicketContent;

/**
 * Port for the classification pipeline. The Messenger handler depends on this
 * interface, not on the concrete retry and fallback implementation.
 */
interface Classifier
{
    public function classify(TicketContent $content, int $retryCount): ClassificationOutcome;
}
