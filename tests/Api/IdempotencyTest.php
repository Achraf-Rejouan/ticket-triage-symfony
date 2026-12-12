<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class IdempotencyTest extends ApiTestCase
{
    #[Test]
    public function sameKeyAndSamePayloadReturnsTheExistingTicket(): void
    {
        $payload = ['subject' => 'Double charge', 'body' => 'I was charged twice for the same order.'];

        $this->postJson('/api/tickets', $payload, 'key-same');
        self::assertSame(202, $this->statusCode());
        $firstId = (string) ($this->jsonBody()['id'] ?? '');

        $this->postJson('/api/tickets', $payload, 'key-same');
        self::assertSame(200, $this->statusCode());
        $replayed = $this->jsonBody();

        self::assertSame($firstId, $replayed['id']);
        self::assertSame('PENDING', $replayed['status']);
        self::assertSame(1, $this->countTickets());
        self::assertSame(1, $this->countMessages());
    }

    #[Test]
    public function sameKeyWithDifferentPayloadIsAConflict(): void
    {
        $this->postJson('/api/tickets', ['subject' => 'Subject', 'body' => 'First body.'], 'key-conflict');
        self::assertSame(202, $this->statusCode());

        $this->postJson('/api/tickets', ['subject' => 'Subject', 'body' => 'Second body.'], 'key-conflict');

        self::assertSame(409, $this->statusCode());
        self::assertStringContainsString('different payload', (string) $this->jsonBody()['error']);
        self::assertSame(1, $this->countTickets());
    }

    #[Test]
    public function differentKeysCreateDifferentTicketsEvenWithTheSamePayload(): void
    {
        $payload = ['subject' => 'Same', 'body' => 'Same text.'];

        $this->postJson('/api/tickets', $payload, 'key-a');
        $firstId = (string) ($this->jsonBody()['id'] ?? '');

        $this->postJson('/api/tickets', $payload, 'key-b');
        $secondId = (string) ($this->jsonBody()['id'] ?? '');

        self::assertNotSame($firstId, $secondId);
        self::assertSame(2, $this->countTickets());
    }

    #[Test]
    public function missingIdempotencyKeyIsRejected(): void
    {
        $this->postJson('/api/tickets', ['subject' => 'Subject', 'body' => 'Body'], null);

        self::assertSame(400, $this->statusCode());
        self::assertStringContainsString('Idempotency-Key', (string) $this->jsonBody()['error']);
        self::assertSame(0, $this->countTickets());
    }

    #[Test]
    public function whitespaceAroundThePayloadDoesNotChangeTheHash(): void
    {
        $this->postJson('/api/tickets', ['subject' => 'Subject', 'body' => 'Body.'], 'key-trim');
        $firstId = (string) ($this->jsonBody()['id'] ?? '');

        $this->postJson('/api/tickets', ['subject' => '  Subject  ', 'body' => "Body.\n"], 'key-trim');

        self::assertSame(200, $this->statusCode());
        self::assertSame($firstId, $this->jsonBody()['id']);
        self::assertSame(1, $this->countTickets());
    }
}
