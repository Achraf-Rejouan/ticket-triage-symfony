<?php

declare(strict_types=1);

namespace App\Application\Classification;

use App\Domain\Enum\ClassificationMethod;
use App\Domain\ValueObject\ClassificationResult;

/**
 * The stored result of a classification: the validated fields, how they were
 * produced, and the metadata required by PRD FR9.
 *
 * "attempts" counts the LLM calls of the delivery that produced this result,
 * plus one for every earlier delivery that was retried. Earlier deliveries
 * only made one call before a transient failure, so this is the number of LLM
 * calls in the normal path. "latencyMs" is the time spent inside LLM calls in
 * the final delivery; it excludes the backoff sleeps between deliveries.
 */
final readonly class ClassificationOutcome
{
    public function __construct(
        public ClassificationResult $result,
        public ClassificationMethod $method,
        public int $attempts,
        public int $latencyMs,
        public ?string $provider,
        public ?string $model,
        public ?int $promptTokens,
        public ?int $completionTokens,
    ) {
    }
}
