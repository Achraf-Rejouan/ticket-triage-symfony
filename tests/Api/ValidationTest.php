<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class ValidationTest extends ApiTestCase
{
    #[Test]
    public function missingSubjectIsRejected(): void
    {
        $this->postJson('/api/tickets', ['body' => 'Body.'], 'key-validation');

        self::assertSame(422, $this->statusCode());
        self::assertSame(0, $this->countTickets());
    }

    #[Test]
    public function emptyBodyIsRejected(): void
    {
        $this->postJson('/api/tickets', ['subject' => 'Subject', 'body' => '   '], 'key-validation');

        self::assertSame(422, $this->statusCode());
        self::assertStringContainsString('must not be empty', (string) $this->jsonBody()['error']);
    }

    #[Test]
    public function nonStringSubjectIsRejected(): void
    {
        $this->postJson('/api/tickets', ['subject' => 42, 'body' => 'Body.'], 'key-validation');

        self::assertSame(422, $this->statusCode());
    }

    #[Test]
    public function oversizedSubjectIsRejected(): void
    {
        $this->postJson('/api/tickets', ['subject' => str_repeat('a', 256), 'body' => 'Body.'], 'key-validation');

        self::assertSame(422, $this->statusCode());
    }

    #[Test]
    public function malformedJsonIsRejected(): void
    {
        $this->client->request(
            'POST',
            '/api/tickets',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_API_KEY' => self::API_KEY,
                'HTTP_IDEMPOTENCY_KEY' => 'key-validation',
            ],
            content: '{"subject": "broken"',
        );

        self::assertSame(400, $this->statusCode());
        self::assertSame(0, $this->countTickets());
    }

    #[Test]
    public function jsonArrayBodyIsRejected(): void
    {
        $this->client->request(
            'POST',
            '/api/tickets',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_API_KEY' => self::API_KEY,
                'HTTP_IDEMPOTENCY_KEY' => 'key-validation',
            ],
            content: '[]',
        );

        self::assertSame(400, $this->statusCode());
    }

    #[Test]
    public function invalidListFiltersAreRejected(): void
    {
        foreach (['status=unknown', 'category=unknown', 'priority=unknown', 'page=0', 'per_page=101'] as $query) {
            $this->getJson('/api/tickets?'.$query);

            self::assertSame(400, $this->statusCode(), $query);
        }
    }
}
