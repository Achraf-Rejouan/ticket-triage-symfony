<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classification;

use App\Application\Classification\ClassificationPipeline;
use App\Application\Classification\LlmClient;
use App\Application\Classification\OutputValidator;
use App\Application\Classification\PermanentLlmError;
use App\Application\Classification\RawLlmOutput;
use App\Application\Classification\TransientLlmError;
use App\Domain\Enum\Category;
use App\Domain\Enum\ClassificationMethod;
use App\Domain\ValueObject\TicketContent;
use App\Infrastructure\Classification\RulesClassifier;
use App\Infrastructure\Llm\FakeLlmBehaviour;
use App\Infrastructure\Llm\FakeLlmClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ClassificationPipelineTest extends TestCase
{
    private FakeLlmClient $llm;

    private ClassificationPipeline $pipeline;

    protected function setUp(): void
    {
        $this->llm = new FakeLlmClient();
        $this->pipeline = new ClassificationPipeline(
            $this->llm,
            new OutputValidator(),
            new RulesClassifier(),
        );
    }

    #[Test]
    public function storesAValidAnswerOnTheFirstCall(): void
    {
        $this->llm->script(FakeLlmBehaviour::Valid);

        $outcome = $this->pipeline->classify($this->content(), 0);

        self::assertSame(ClassificationMethod::Llm, $outcome->method);
        self::assertSame(Category::TechnicalIssue, $outcome->result->category);
        self::assertSame(1, $outcome->attempts);
        self::assertSame('fake', $outcome->provider);
        self::assertSame('fake-model', $outcome->model);
        self::assertSame(12, $outcome->promptTokens);
        self::assertSame(8, $outcome->completionTokens);
        self::assertGreaterThanOrEqual(0, $outcome->latencyMs);
    }

    #[Test]
    public function repromptsOnceWithTheValidationError(): void
    {
        $this->llm->script(FakeLlmBehaviour::InvalidJson, FakeLlmBehaviour::Valid);

        $outcome = $this->pipeline->classify($this->content(), 0);

        self::assertSame(ClassificationMethod::Llm, $outcome->method);
        self::assertSame(2, $outcome->attempts);
        self::assertSame(2, $this->llm->calls());
        self::assertStringContainsString('not valid JSON', (string) $this->llm->lastValidationError());
        self::assertSame(24, $outcome->promptTokens);
        self::assertSame(16, $outcome->completionTokens);
    }

    #[Test]
    public function fallsBackWhenTheRepromptIsAlsoInvalid(): void
    {
        $this->llm->script(FakeLlmBehaviour::InvalidJson, FakeLlmBehaviour::OutOfSchema);

        $outcome = $this->pipeline->classify($this->content(), 0);

        self::assertSame(ClassificationMethod::Rules, $outcome->method);
        self::assertSame(2, $outcome->attempts);
        self::assertNull($outcome->provider);
        self::assertNull($outcome->model);
        self::assertSame(24, $outcome->promptTokens);
        self::assertSame(16, $outcome->completionTokens);
    }

    #[Test]
    public function rethrowsATransientErrorWhileRetriesRemain(): void
    {
        $this->llm->script(FakeLlmBehaviour::Timeout);

        $this->expectException(TransientLlmError::class);

        try {
            $this->pipeline->classify($this->content(), 2);
        } finally {
            self::assertSame(1, $this->llm->calls());
        }
    }

    #[Test]
    public function fallsBackWhenTheTransportHasNoRetriesLeft(): void
    {
        $this->llm->script(FakeLlmBehaviour::ServerError);

        $outcome = $this->pipeline->classify($this->content(), 3);

        self::assertSame(ClassificationMethod::Rules, $outcome->method);
        self::assertSame(4, $outcome->attempts);
        self::assertNull($outcome->provider);
    }

    #[Test]
    public function fallsBackImmediatelyOnAPermanentError(): void
    {
        $llm = new class implements LlmClient {
            public function classify(TicketContent $content, ?string $validationError = null): RawLlmOutput
            {
                throw new PermanentLlmError('Missing API key.');
            }
        };

        $pipeline = new ClassificationPipeline($llm, new OutputValidator(), new RulesClassifier());

        $outcome = $pipeline->classify($this->content(), 0);

        self::assertSame(ClassificationMethod::Rules, $outcome->method);
        self::assertSame(1, $outcome->attempts);
    }

    private function content(): TicketContent
    {
        return TicketContent::fromArray([
            'subject' => 'Printer down',
            'body' => 'Nothing prints since this morning.',
        ]);
    }
}
