<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class AuthenticationTest extends ApiTestCase
{
    #[Test]
    public function requestWithoutApiKeyIsRejected(): void
    {
        $this->postJson('/api/tickets', ['subject' => 'Subject', 'body' => 'Body'], 'key-auth', null);

        self::assertSame(401, $this->statusCode());
        self::assertSame('The X-API-Key header is required.', $this->jsonBody()['error']);
        self::assertSame(0, $this->countTickets());
    }

    #[Test]
    public function requestWithWrongApiKeyIsRejected(): void
    {
        $this->postJson('/api/tickets', ['subject' => 'Subject', 'body' => 'Body'], 'key-auth', 'wrong-key');

        self::assertSame(401, $this->statusCode());
        self::assertSame('Invalid API key.', $this->jsonBody()['error']);
    }

    #[Test]
    public function readEndpointsRequireTheApiKeyToo(): void
    {
        $this->getJson('/api/tickets', null);

        self::assertSame(401, $this->statusCode());
    }

    #[Test]
    public function healthEndpointDoesNotRequireTheApiKey(): void
    {
        $this->getJson('/health', null);

        self::assertSame(200, $this->statusCode());
    }
}
