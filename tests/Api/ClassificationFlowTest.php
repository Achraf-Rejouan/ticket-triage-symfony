<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Application\Message\ClassifyTicket;
use App\Infrastructure\Llm\FakeLlmBehaviour;
use App\Infrastructure\Llm\FakeLlmClient;
use App\Infrastructure\Messenger\MarkTicketFailedListener;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Worker;

final class ClassificationFlowTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->fake()->reset();
    }

    #[Test]
    public function postEnqueuesTheMessageAndTheWorkerStoresTheLlmResult(): void
    {
        $this->fake()->script(FakeLlmBehaviour::Valid);

        $id = $this->createTicket('Printer down', 'Nothing prints since this morning.', 'flow-valid');

        self::assertSame(1, $this->countMessages());

        $this->consume(1);

        self::assertSame(0, $this->countMessages());

        $ticket = $this->fetchTicket($id);
        $classification = $this->classification($ticket);

        self::assertSame('CLASSIFIED', $ticket['status']);
        self::assertSame('technical_issue', $classification['category']);
        self::assertSame('high', $classification['priority']);
        self::assertSame('en', $classification['language']);
        self::assertSame('Scripted fake classification.', $classification['summary']);
        self::assertSame('llm', $classification['method']);
        self::assertSame('fake', $classification['provider']);
        self::assertSame('fake-model', $classification['model']);
        self::assertSame(1, $classification['attempts']);
        self::assertIsInt($classification['latency_ms']);
        self::assertGreaterThanOrEqual(0, $classification['latency_ms']);
        self::assertSame(12, $classification['prompt_tokens']);
        self::assertSame(8, $classification['completion_tokens']);
    }

    #[Test]
    public function invalidJsonIsRepromptedOnceAndThenStored(): void
    {
        $this->fake()->script(FakeLlmBehaviour::InvalidJson, FakeLlmBehaviour::Valid);

        $id = $this->createTicket('Printer down', 'Nothing prints.', 'flow-reprompt');

        $this->consume(1);

        $ticket = $this->fetchTicket($id);
        $classification = $this->classification($ticket);

        self::assertSame('CLASSIFIED', $ticket['status']);
        self::assertSame('llm', $classification['method']);
        self::assertSame(2, $classification['attempts']);
    }

    #[Test]
    public function twoInvalidAnswersFallBackToTheRulesClassifier(): void
    {
        $this->fake()->script(FakeLlmBehaviour::InvalidJson, FakeLlmBehaviour::OutOfSchema);

        $id = $this->createTicket(
            'Facture',
            "J'ai été prélevé deux fois pour la même commande, c'est urgent.",
            'flow-fallback',
        );

        $this->consume(1);

        $ticket = $this->fetchTicket($id);
        $classification = $this->classification($ticket);

        self::assertSame('FALLBACK', $ticket['status']);
        self::assertSame('billing', $classification['category']);
        self::assertSame('urgent', $classification['priority']);
        self::assertSame('fr', $classification['language']);
        self::assertSame('rules', $classification['method']);
        self::assertNull($classification['provider']);
        self::assertNull($classification['model']);
        self::assertSame(2, $classification['attempts']);
        self::assertSame(24, $classification['prompt_tokens']);
        self::assertSame(16, $classification['completion_tokens']);
    }

    #[Test]
    public function aTransientErrorIsRetriedByTheTransport(): void
    {
        $this->fake()->script(FakeLlmBehaviour::Timeout, FakeLlmBehaviour::Valid);

        $id = $this->createTicket('Printer down', 'Nothing prints.', 'flow-retry');

        $this->consume(2);

        $ticket = $this->fetchTicket($id);
        $classification = $this->classification($ticket);

        self::assertSame('CLASSIFIED', $ticket['status']);
        self::assertSame('llm', $classification['method']);
        self::assertSame(2, $classification['attempts']);
    }

    #[Test]
    public function exhaustedRetriesFallBackAndKeepTheTicket(): void
    {
        $this->fake()->script(
            FakeLlmBehaviour::Timeout,
            FakeLlmBehaviour::Timeout,
            FakeLlmBehaviour::Timeout,
            FakeLlmBehaviour::Timeout,
        );

        $id = $this->createTicket('Printer down', 'Nothing prints.', 'flow-exhausted');

        $this->consume(4);

        $ticket = $this->fetchTicket($id);
        $classification = $this->classification($ticket);

        self::assertSame('FALLBACK', $ticket['status']);
        self::assertSame('rules', $classification['method']);
        self::assertSame(4, $classification['attempts']);
    }

    #[Test]
    public function aMessageThatWillNotBeRetriedMarksTheTicketFailed(): void
    {
        $id = $this->createTicket('Printer down', 'Nothing prints.', 'flow-failed');

        $listener = static::getContainer()->get(MarkTicketFailedListener::class);
        self::assertInstanceOf(MarkTicketFailedListener::class, $listener);

        $listener(new WorkerMessageFailedEvent(
            new Envelope(new ClassifyTicket($id)),
            'async',
            new \RuntimeException('The fallback itself failed.'),
        ));

        self::assertSame('FAILED', $this->fetchTicket($id)['status']);
    }

    #[Test]
    public function aMessageThatWillBeRetriedLeavesTheTicketPending(): void
    {
        $id = $this->createTicket('Printer down', 'Nothing prints.', 'flow-will-retry');

        $listener = static::getContainer()->get(MarkTicketFailedListener::class);
        self::assertInstanceOf(MarkTicketFailedListener::class, $listener);

        $event = new WorkerMessageFailedEvent(
            new Envelope(new ClassifyTicket($id)),
            'async',
            new \RuntimeException('A transient failure.'),
        );
        $event->setForRetry();

        $listener($event);

        self::assertSame('PENDING', $this->fetchTicket($id)['status']);
    }

    private function fake(): FakeLlmClient
    {
        $fake = static::getContainer()->get(FakeLlmClient::class);
        self::assertInstanceOf(FakeLlmClient::class, $fake);

        return $fake;
    }

    private function createTicket(string $subject, string $body, string $key): string
    {
        $this->postJson('/api/tickets', ['subject' => $subject, 'body' => $body], $key);

        self::assertSame(202, $this->statusCode());

        return (string) ($this->jsonBody()['id'] ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchTicket(string $id): array
    {
        $this->getJson('/api/tickets/'.$id);

        self::assertSame(200, $this->statusCode());

        return $this->jsonBody();
    }

    /**
     * @param array<string, mixed> $ticket
     *
     * @return array<string, mixed>
     */
    private function classification(array $ticket): array
    {
        $classification = $ticket['classification'] ?? null;

        if ($classification instanceof \stdClass) {
            $classification = get_object_vars($classification);
        }

        self::assertIsArray($classification);

        return $classification;
    }

    private function consume(int $limit): void
    {
        $container = static::getContainer();

        $transport = $container->get('messenger.transport.async');
        self::assertInstanceOf(ReceiverInterface::class, $transport);

        $bus = $container->get('messenger.bus.default');
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $dispatcher = $container->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        // The real Messenger worker, the real Doctrine transport and the real
        // retry listener. The listener stops the worker after N received
        // messages, counting retries the same way messenger:consume --limit does.
        $dispatcher->addSubscriber(new StopWorkerOnMessageLimitListener($limit));

        $worker = new Worker(['async' => $transport], $bus, $dispatcher);
        $worker->run(['sleep' => 100_000, 'time_limit' => 30]);
    }
}
