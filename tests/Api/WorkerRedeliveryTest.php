<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Worker;

/**
 * Kills a real worker process while it is handling a message. The Doctrine
 * transport keeps the row because the worker never acknowledged it; the test
 * transport's redeliver_timeout is 2 seconds, so a new worker can pick it up.
 */
final class WorkerRedeliveryTest extends ApiTestCase
{
    /** @var resource|null */
    private $workerProcess;

    /** @var array<int, resource> */
    private array $workerPipes = [];

    protected function tearDown(): void
    {
        $this->stopWorker();

        parent::tearDown();
    }

    #[Test]
    public function aKilledWorkerLeavesTheMessageForRedeliveryAndOnlyOneClassificationIsStored(): void
    {
        $id = $this->createTicket(
            'Printer down',
            'Nothing prints since this morning.',
            'killed-worker',
        );

        self::assertSame(1, $this->countMessages());

        $this->startWorker();

        try {
            $this->waitForDelivery();
            // The fake sleeps for 10 seconds inside the handler. Waiting here
            // makes the kill happen while the handler is running, not between
            // two polls of an idle worker.
            usleep(500_000);
        } finally {
            $this->stopWorker();
        }

        self::assertSame(1, $this->countMessages(), 'The unacknowledged message must stay in the queue.');
        self::assertSame(1, $this->countDeliveredMessages(), 'The killed worker had delivered the message.');
        self::assertSame(0, $this->countClassifications(), 'The handler must not have written a classification.');
        self::assertSame('PENDING', $this->fetchTicket($id)['status']);

        // The test environment sets redeliver_timeout to 2 seconds.
        sleep(3);

        $this->consume(1);

        $ticket = $this->fetchTicket($id);
        $classification = $this->classification($ticket);

        self::assertSame('CLASSIFIED', $ticket['status']);
        self::assertSame('llm', $classification['method']);
        self::assertSame(1, $this->countClassifications(), 'Redelivery must not create a second classification.');
        self::assertSame(0, $this->countMessages());
    }

    private function startWorker(): void
    {
        $env = getenv();

        $env['APP_ENV'] = 'test';
        $env['APP_DEBUG'] = '1';
        $env['FAKE_LLM_DELAY_MS'] = '10000';

        $command = [
            PHP_BINARY,
            'bin/console',
            'messenger:consume',
            'async',
            '--time-limit=30',
            '--memory-limit=128M',
            '--no-interaction',
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__, 2), $env);

        if (!is_resource($process)) {
            self::fail('Could not start the messenger:consume subprocess.');
        }

        $this->workerProcess = $process;

        /* @var array<int, resource> $pipes */
        $this->workerPipes = $pipes;
    }

    private function stopWorker(): void
    {
        if (is_resource($this->workerProcess)) {
            // 9 is SIGKILL on Linux: no shutdown handler, no acknowledgement.
            proc_terminate($this->workerProcess, 9);
        }

        foreach ($this->workerPipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        if (is_resource($this->workerProcess)) {
            proc_close($this->workerProcess);
        }

        $this->workerProcess = null;
        $this->workerPipes = [];
    }

    private function waitForDelivery(): void
    {
        $deadline = microtime(true) + 10.0;

        while (microtime(true) < $deadline) {
            if ($this->countDeliveredMessages() > 0) {
                return;
            }

            usleep(100_000);
        }

        self::fail('The worker did not receive the message within 10 seconds. stderr: '.$this->workerErrorOutput());
    }

    private function workerErrorOutput(): string
    {
        if (!isset($this->workerPipes[2]) || !is_resource($this->workerPipes[2])) {
            return '';
        }

        stream_set_blocking($this->workerPipes[2], false);
        $output = stream_get_contents($this->workerPipes[2]);

        return false === $output ? '' : $output;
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
        $worker->run(['sleep' => 100_000, 'time_limit' => 15]);
    }
}
