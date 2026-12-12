<?php

declare(strict_types=1);

namespace App\Application\Classification;

use App\Domain\Enum\ClassificationMethod;
use App\Domain\ValueObject\ClassificationResult;
use App\Domain\ValueObject\TicketContent;

/**
 * LLM call -> validate -> one re-prompt with the validation error -> rules.
 *
 * Invalid output is handled inside one delivery: it is not a transient
 * provider error, so it does not consume a Messenger retry. Transient errors
 * are rethrown until the transport has retried three times; on the fourth
 * delivery (retryCount 3) the pipeline falls back instead of throwing again.
 */
final readonly class ClassificationPipeline implements Classifier
{
    private const int MAX_RETRIES = 3;

    public function __construct(
        private LlmClient $llm,
        private OutputValidator $validator,
        private FallbackClassifier $fallback,
    ) {
    }

    public function classify(TicketContent $content, int $retryCount): ClassificationOutcome
    {
        $attempts = max(0, $retryCount);
        $latencyMs = 0;
        $promptTokens = null;
        $completionTokens = null;
        $validationError = null;
        $reprompted = false;

        while (true) {
            ++$attempts;
            $startedAt = hrtime(true);

            try {
                $raw = $this->llm->classify($content, $validationError);
            } catch (TransientLlmError $error) {
                $latencyMs += self::elapsedMs($startedAt);

                if ($retryCount >= self::MAX_RETRIES) {
                    return $this->fallback($content, $attempts, $latencyMs, $promptTokens, $completionTokens);
                }

                // Let Messenger retry with the configured exponential backoff.
                throw $error;
            } catch (PermanentLlmError) {
                $latencyMs += self::elapsedMs($startedAt);

                return $this->fallback($content, $attempts, $latencyMs, $promptTokens, $completionTokens);
            }

            $latencyMs += self::elapsedMs($startedAt);
            $promptTokens = self::addTokens($promptTokens, $raw->promptTokens);
            $completionTokens = self::addTokens($completionTokens, $raw->completionTokens);

            try {
                $result = $this->validator->validate($raw->content);

                return new ClassificationOutcome(
                    $result,
                    ClassificationMethod::Llm,
                    $attempts,
                    $latencyMs,
                    $raw->provider,
                    $raw->model,
                    $promptTokens,
                    $completionTokens,
                );
            } catch (InvalidLlmOutput $error) {
                if ($reprompted) {
                    return $this->fallback($content, $attempts, $latencyMs, $promptTokens, $completionTokens);
                }

                $reprompted = true;
                $validationError = $error->getMessage();
            }
        }
    }

    private function fallback(
        TicketContent $content,
        int $attempts,
        int $latencyMs,
        ?int $promptTokens,
        ?int $completionTokens,
    ): ClassificationOutcome {
        /** @var ClassificationResult $result */
        $result = $this->fallback->classify($content);

        // provider and model are null on purpose: the stored fields describe
        // the rules classifier, not the LLM that failed.
        return new ClassificationOutcome(
            $result,
            ClassificationMethod::Rules,
            $attempts,
            $latencyMs,
            null,
            null,
            $promptTokens,
            $completionTokens,
        );
    }

    private static function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }

    private static function addTokens(?int $total, ?int $value): ?int
    {
        if (null === $total && null === $value) {
            return null;
        }

        return ($total ?? 0) + ($value ?? 0);
    }
}
