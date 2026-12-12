<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use App\Application\Classification\LlmClient;
use App\Application\Classification\RawLlmOutput;
use App\Application\Classification\TransientLlmError;
use App\Domain\ValueObject\TicketContent;

/**
 * Test double for the external provider. It is bound only in the test
 * environment and its results are never reported as model performance.
 *
 * Each call consumes the next scripted behaviour. When the script is empty a
 * valid answer is returned, so a test only scripts the interesting calls.
 */
final class FakeLlmClient implements LlmClient
{
    /**
     * @var list<FakeLlmBehaviour>
     */
    private array $script = [];

    private int $calls = 0;

    private ?string $lastValidationError = null;

    public function script(FakeLlmBehaviour ...$behaviours): void
    {
        $this->script = array_values($behaviours);
    }

    public function reset(): void
    {
        $this->script = [];
        $this->calls = 0;
        $this->lastValidationError = null;
    }

    public function calls(): int
    {
        return $this->calls;
    }

    public function lastValidationError(): ?string
    {
        return $this->lastValidationError;
    }

    public function classify(TicketContent $content, ?string $validationError = null): RawLlmOutput
    {
        ++$this->calls;
        $this->lastValidationError = $validationError;

        // The killed-worker test starts a real messenger:consume subprocess and
        // needs time to kill it while the handler is running. Only that
        // subprocess sets this variable; the in-process workers do not.
        $delayMs = (int) (getenv('FAKE_LLM_DELAY_MS') ?: 0);

        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }

        $behaviour = array_shift($this->script) ?? FakeLlmBehaviour::Valid;

        return match ($behaviour) {
            FakeLlmBehaviour::Valid => $this->valid(),
            FakeLlmBehaviour::FencedValid => $this->fencedValid(),
            FakeLlmBehaviour::InvalidJson => $this->invalidJson(),
            FakeLlmBehaviour::OutOfSchema => $this->outOfSchema(),
            FakeLlmBehaviour::Timeout => throw new TransientLlmError('The LLM request timed out (simulated).'),
            FakeLlmBehaviour::RateLimited => throw new TransientLlmError('The LLM provider returned HTTP 429 (simulated).'),
            FakeLlmBehaviour::ServerError => throw new TransientLlmError('The LLM provider returned HTTP 500 (simulated).'),
        };
    }

    private function valid(): RawLlmOutput
    {
        return new RawLlmOutput(
            '{"category":"technical_issue","priority":"high","language":"en","summary":"Scripted fake classification."}',
            'fake',
            'fake-model',
            12,
            8,
        );
    }

    private function fencedValid(): RawLlmOutput
    {
        return new RawLlmOutput(
            "```json\n{\"category\":\"technical_issue\",\"priority\":\"high\",\"language\":\"en\",\"summary\":\"Scripted fenced classification.\"}\n```",
            'fake',
            'fake-model',
            12,
            8,
        );
    }

    private function invalidJson(): RawLlmOutput
    {
        return new RawLlmOutput('{"category": "technical_issue"', 'fake', 'fake-model', 12, 8);
    }

    private function outOfSchema(): RawLlmOutput
    {
        return new RawLlmOutput(
            '{"category":"sales","priority":"high","language":"en","summary":"Out of schema."}',
            'fake',
            'fake-model',
            12,
            8,
        );
    }
}
