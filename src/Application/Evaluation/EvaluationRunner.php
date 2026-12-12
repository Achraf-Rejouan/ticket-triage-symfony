<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Application\Classification\FallbackClassifier;
use App\Application\Classification\InvalidLlmOutput;
use App\Application\Classification\JsonCodeFence;
use App\Application\Classification\LlmClient;
use App\Application\Classification\OutputValidator;
use App\Application\Classification\PermanentLlmError;
use App\Application\Classification\TransientLlmError;
use App\Domain\ValueObject\ClassificationResult;

/**
 * Runs the evaluation set through one classifier.
 *
 * The rules run is the deterministic baseline. The LLM run calls the provider
 * directly: one validation, one re-prompt on invalid output, and no Messenger
 * retries or rules fallback. A ticket that still has no valid answer is a
 * failure, not a fallback.
 */
final readonly class EvaluationRunner
{
    public function __construct(
        private LlmClient $llm,
        private OutputValidator $validator,
        private FallbackClassifier $rules,
    ) {
    }

    /**
     * @param list<LabeledTicket> $tickets
     */
    public function runRules(array $tickets): RunResult
    {
        $predictions = [];

        foreach ($tickets as $ticket) {
            $startedAt = hrtime(true);
            $result = $this->rules->classify($ticket->content);
            $predictions[] = new TicketPrediction(
                $ticket,
                $result->category,
                $result->priority,
                $result->language,
                self::elapsedMs($startedAt),
            );
        }

        return new RunResult($predictions, 0, 0, 0, 0, 0, null, null);
    }

    /**
     * @param list<LabeledTicket> $tickets
     */
    public function runLlm(array $tickets): RunResult
    {
        $predictions = [];
        $invalidOutputs = 0;
        $reprompts = 0;
        $fenceStrips = 0;
        $providerErrors = 0;
        $failedTickets = 0;
        $promptTokens = null;
        $completionTokens = null;

        foreach ($tickets as $ticket) {
            $startedAt = hrtime(true);
            $validationError = null;
            $classification = null;

            foreach ([1, 2] as $attempt) {
                try {
                    $raw = $this->llm->classify($ticket->content, $validationError);
                } catch (TransientLlmError|PermanentLlmError) {
                    ++$providerErrors;

                    break;
                }

                $promptTokens = self::addTokens($promptTokens, $raw->promptTokens);
                $completionTokens = self::addTokens($completionTokens, $raw->completionTokens);

                $fence = JsonCodeFence::strip($raw->content);

                if ($fence->wasFenced) {
                    ++$fenceStrips;
                }

                try {
                    $classification = $this->validator->validate($fence->json);

                    break;
                } catch (InvalidLlmOutput $error) {
                    ++$invalidOutputs;

                    if (2 === $attempt) {
                        break;
                    }

                    $validationError = $error->getMessage();
                    ++$reprompts;
                }
            }

            if (!$classification instanceof ClassificationResult) {
                ++$failedTickets;
            }

            $predictions[] = new TicketPrediction(
                $ticket,
                $classification?->category,
                $classification?->priority,
                $classification?->language,
                self::elapsedMs($startedAt),
            );
        }

        return new RunResult(
            $predictions,
            $invalidOutputs,
            $reprompts,
            $fenceStrips,
            $providerErrors,
            $failedTickets,
            $promptTokens,
            $completionTokens,
        );
    }

    private static function elapsedMs(int $startedAt): float
    {
        return (hrtime(true) - $startedAt) / 1_000_000;
    }

    private static function addTokens(?int $total, ?int $value): ?int
    {
        if (null === $total && null === $value) {
            return null;
        }

        return ($total ?? 0) + ($value ?? 0);
    }
}
