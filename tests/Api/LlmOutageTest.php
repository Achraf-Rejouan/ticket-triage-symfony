<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Infrastructure\Llm\FakeLlmBehaviour;
use App\Infrastructure\Llm\FakeLlmClient;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Worker;

/**
 * PRD §8: with the provider down for every call, every ticket must still reach
 * a result. The transport retries three times per ticket, then the pipeline
 * falls back to rules; no ticket and no message may be left behind.
 */
final class LlmOutageTest extends ApiTestCase
{
    #[Test]
    public function everyTicketFallsBackWhenTheProviderIsDownForAllOfThem(): void
    {
        $ids = [];

        foreach (['outage-1', 'outage-2', 'outage-3'] as $index => $key) {
            $ids[] = $this->createTicket(
                'Printer '.$index,
                'Nothing prints on printer '.$index.'.',
                $key,
            );
        }

        self::assertSame(3, $this->countMessages());

        // Four deliveries per ticket: the first three are retried by the
        // transport, the fourth falls back to rules.
        $this->fake()->script(...array_fill(0, 12, FakeLlmBehaviour::ServerError));

        $this->consume(12);

        self::assertSame(0, $this->countMessages(), 'No message may be left in the queue.');
        self::assertSame(3, $this->countTickets(), 'No ticket may be lost.');
        self::assertSame(3, $this->countClassifications());

        foreach ($ids as $id) {
            $ticket = $this->fetchTicket($id);
            $classification = $this->classification($ticket);

            self::assertSame('FALLBACK', $ticket['status']);
            self::assertSame('rules', $classification['method']);
            self::assertSame(4, $classification['attempts']);
            self::assertNull($classification['provider']);
            self::assertNull($classification['model']);
        }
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

        $dispatcher->addSubscriber(new StopWorkerOnMessageLimitListener($limit));

        $worker = new Worker(['async' => $transport], $bus, $dispatcher);
        $worker->run(['sleep' => 100_000, 'time_limit' => 60]);
    }
}
