<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/**
 * Everything one evaluation run produced: one prediction per ticket and the
 * counters that describe how the LLM behaved.
 */
final readonly class RunResult
{
    /**
     * @param list<TicketPrediction> $predictions
     */
    public function __construct(
        public array $predictions,
        public int $invalidOutputs,
        public int $reprompts,
        public int $fenceStrips,
        public int $providerErrors,
        public int $failedTickets,
        public ?int $promptTokens,
        public ?int $completionTokens,
    ) {
    }
}
