<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Kernel;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

/**
 * PRD §8: when the database is unreachable, /health must report 503. The test
 * boots the real kernel with a DATABASE_URL that points at a closed port, so
 * the failure is a real connection refusal, then restores the working URL and
 * checks recovery. Nothing is mocked.
 */
final class DatabaseUnavailableTest extends ApiTestCase
{
    #[Test]
    public function healthReturns503WhenTheDatabaseIsUnreachableAndRecoversAfterwards(): void
    {
        $url = $this->databaseUrl();

        $healthy = $this->healthResponse($url);
        self::assertSame(200, $healthy->getStatusCode());
        self::assertSame(['status' => 'ok', 'database' => 'ok'], $this->json($healthy));

        try {
            $down = $this->healthResponse($this->unreachableUrl($url));

            self::assertSame(503, $down->getStatusCode());
            self::assertSame(
                ['status' => 'error', 'database' => 'unavailable'],
                $this->json($down),
            );
        } finally {
            $this->setDatabaseUrl($url);
        }

        $recovered = $this->healthResponse($url);
        self::assertSame(200, $recovered->getStatusCode());
        self::assertSame(['status' => 'ok', 'database' => 'ok'], $this->json($recovered));
    }

    private function healthResponse(string $databaseUrl): Response
    {
        $this->setDatabaseUrl($databaseUrl);

        // A dedicated kernel reads the current environment; the suite's main
        // kernel keeps its own working connection.
        $kernel = new Kernel('test', true);

        try {
            $client = new KernelBrowser($kernel);
            $client->request('GET', '/health');

            return $client->getResponse();
        } finally {
            $kernel->shutdown();
        }
    }

    private function databaseUrl(): string
    {
        $url = getenv('DATABASE_URL');

        if (!is_string($url) || '' === $url) {
            $url = $_ENV['DATABASE_URL'] ?? $_SERVER['DATABASE_URL'] ?? null;
        }

        self::assertIsString($url);
        self::assertNotSame('', $url);

        return $url;
    }

    private function setDatabaseUrl(string $url): void
    {
        $_ENV['DATABASE_URL'] = $url;
        $_SERVER['DATABASE_URL'] = $url;
        putenv('DATABASE_URL='.$url);
    }

    private function unreachableUrl(string $url): string
    {
        $parts = parse_url($url);
        self::assertIsArray($parts);

        $scheme = $parts['scheme'] ?? null;
        $path = $parts['path'] ?? null;
        $user = $parts['user'] ?? null;
        $pass = $parts['pass'] ?? null;
        $query = $parts['query'] ?? null;

        self::assertIsString($scheme);
        self::assertIsString($path);

        $credentials = '';

        if (is_string($user)) {
            $credentials = $user;
            if (is_string($pass)) {
                $credentials .= ':'.$pass;
            }
            $credentials .= '@';
        }

        return $scheme.'://'.$credentials.'127.0.0.1:1'.$path.(is_string($query) ? '?'.$query : '');
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
