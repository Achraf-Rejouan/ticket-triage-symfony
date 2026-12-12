<?php

declare(strict_types=1);

namespace App\Tests;

use App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Base class for tests that hit the API against the real PostgreSQL test
 * database. The database is created and migrated once per PHPUnit process,
 * and the ticket tables are truncated before every test.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected const string API_KEY = 'test-api-key';

    private static bool $schemaReady = false;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureDatabaseSchema();

        $this->client = static::createClient();
        $this->connection()->executeStatement('TRUNCATE TABLE classifications, tickets, messenger_messages CASCADE');
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function postJson(
        string $uri,
        array $payload,
        ?string $idempotencyKey = 'test-key',
        ?string $apiKey = self::API_KEY,
    ): void {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if (null !== $apiKey) {
            $server['HTTP_X_API_KEY'] = $apiKey;
        }

        if (null !== $idempotencyKey) {
            $server['HTTP_IDEMPOTENCY_KEY'] = $idempotencyKey;
        }

        $this->client->request(
            'POST',
            $uri,
            server: $server,
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    protected function getJson(string $uri, ?string $apiKey = self::API_KEY): void
    {
        $server = null === $apiKey ? [] : ['HTTP_X_API_KEY' => $apiKey];

        $this->client->request('GET', $uri, server: $server);
    }

    /**
     * @return array<string, mixed>
     */
    protected function jsonBody(): array
    {
        $content = $this->client->getResponse()->getContent();

        if (false === $content) {
            throw new \RuntimeException('The response has no body.');
        }

        $decoded = json_decode($content, false, 512, JSON_THROW_ON_ERROR);

        if (!$decoded instanceof \stdClass) {
            throw new \RuntimeException('The response body is not a JSON object.');
        }

        return get_object_vars($decoded);
    }

    protected function statusCode(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function countTickets(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM tickets');
    }

    protected function countMessages(string $queue = 'default'): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :queue',
            ['queue' => $queue],
        );
    }

    protected function countDeliveredMessages(string $queue = 'default'): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :queue AND delivered_at IS NOT NULL',
            ['queue' => $queue],
        );
    }

    protected function countClassifications(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM classifications');
    }

    private function connection(): Connection
    {
        $registry = static::getContainer()->get('doctrine');

        if (!$registry instanceof ManagerRegistry) {
            throw new \LogicException('The Doctrine registry is not available.');
        }

        $connection = $registry->getConnection();

        if (!$connection instanceof Connection) {
            throw new \LogicException('The Doctrine connection is not available.');
        }

        return $connection;
    }

    private static function ensureDatabaseSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }

        // A dedicated kernel: WebTestCase::createClient() refuses to run if the
        // shared test kernel has already been booted by KernelTestCase.
        $kernel = new Kernel('test', true);
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        $commands = [
            ['command' => 'doctrine:database:create', '--if-not-exists' => true],
            ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true],
        ];

        try {
            foreach ($commands as $arguments) {
                if (0 !== $application->run(new ArrayInput($arguments), $output)) {
                    throw new \RuntimeException('Test database setup failed: '.$output->fetch());
                }
            }
        } finally {
            $kernel->shutdown();
        }

        self::$schemaReady = true;
    }
}
