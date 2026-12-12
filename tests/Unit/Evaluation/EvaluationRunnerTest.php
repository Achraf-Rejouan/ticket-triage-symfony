<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evaluation;

use App\Application\Classification\OutputValidator;
use App\Application\Evaluation\EvaluationRunner;
use App\Application\Evaluation\LabeledTicket;
use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use App\Domain\ValueObject\TicketContent;
use App\Infrastructure\Classification\RulesClassifier;
use App\Infrastructure\Llm\FakeLlmBehaviour;
use App\Infrastructure\Llm\FakeLlmClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EvaluationRunnerTest extends TestCase
{
    private FakeLlmClient $llm;
    private EvaluationRunner $runner;

    protected function setUp(): void
    {
        $this->llm = new FakeLlmClient();
        $this->runner = new EvaluationRunner($this->llm, new OutputValidator(), new RulesClassifier());
    }

    #[Test]
    public function theRulesRunAlwaysProducesAPrediction(): void
    {
        $run = $this->runner->runRules([$this->ticket('eval-0001')]);

        self::assertCount(1, $run->predictions);
        self::assertFalse($run->predictions[0]->failed());
        self::assertSame(0, $run->failedTickets);
        self::assertSame(0, $run->fenceStrips);
    }

    #[Test]
    public function anInvalidAnswerIsRepromptedOnceAndCanSucceed(): void
    {
        // Ticket 1: valid. Ticket 2: invalid, then valid after the re-prompt.
        $this->llm->script(FakeLlmBehaviour::Valid, FakeLlmBehaviour::InvalidJson, FakeLlmBehaviour::Valid);

        $run = $this->runner->runLlm([$this->ticket('eval-0001'), $this->ticket('eval-0002')]);

        self::assertSame(1, $run->invalidOutputs);
        self::assertSame(1, $run->reprompts);
        self::assertSame(0, $run->failedTickets);
        self::assertSame(0, $run->fenceStrips);
        self::assertSame(Category::TechnicalIssue, $run->predictions[1]->category);
        // Three calls in total, 12 prompt and 8 completion tokens each.
        self::assertSame(36, $run->promptTokens);
        self::assertSame(24, $run->completionTokens);
    }

    #[Test]
    public function aSecondInvalidAnswerIsAFailureWithoutFallback(): void
    {
        $this->llm->script(FakeLlmBehaviour::InvalidJson, FakeLlmBehaviour::InvalidJson);

        $run = $this->runner->runLlm([$this->ticket('eval-0001')]);

        self::assertSame(2, $run->invalidOutputs);
        self::assertSame(1, $run->reprompts);
        self::assertSame(0, $run->providerErrors);
        self::assertSame(1, $run->failedTickets);
        self::assertTrue($run->predictions[0]->failed());
        self::assertNull($run->predictions[0]->category);
        self::assertNull($run->predictions[0]->priority);
        self::assertNull($run->predictions[0]->language);
    }

    #[Test]
    public function aProviderErrorIsCountedAsAFailure(): void
    {
        $this->llm->script(FakeLlmBehaviour::Timeout);

        $run = $this->runner->runLlm([$this->ticket('eval-0001')]);

        self::assertSame(1, $run->providerErrors);
        self::assertSame(1, $run->failedTickets);
        self::assertSame(1, $this->llm->calls());
    }

    #[Test]
    public function aFencedAnswerIsValidAndTheFenceIsCounted(): void
    {
        $this->llm->script(FakeLlmBehaviour::FencedValid);

        $run = $this->runner->runLlm([$this->ticket('eval-0001')]);

        self::assertSame(1, $run->fenceStrips);
        self::assertSame(0, $run->invalidOutputs);
        self::assertSame(0, $run->failedTickets);
        self::assertSame(Category::TechnicalIssue, $run->predictions[0]->category);
    }

    private function ticket(string $id): LabeledTicket
    {
        return new LabeledTicket(
            $id,
            TicketContent::fromArray(['subject' => 'Invoice question', 'body' => 'The invoice amount is wrong.']),
            Category::TechnicalIssue,
            Priority::High,
            Language::English,
        );
    }
}
