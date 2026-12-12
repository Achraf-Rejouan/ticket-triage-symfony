<?php

declare(strict_types=1);

namespace App\Application\Classification;

use App\Domain\ValueObject\ClassificationResult;
use App\Domain\ValueObject\TicketContent;

/**
 * Port for the deterministic fallback used when the LLM cannot produce a
 * valid classification. It is in the application layer so the pipeline can
 * depend on it without knowing the keyword implementation.
 */
interface FallbackClassifier
{
    public function classify(TicketContent $content): ClassificationResult;
}
