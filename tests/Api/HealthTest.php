<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class HealthTest extends ApiTestCase
{
    #[Test]
    public function healthReportsTheDatabaseAsAvailable(): void
    {
        $this->getJson('/health', null);

        self::assertSame(200, $this->statusCode());

        $body = $this->jsonBody();

        self::assertSame('ok', $body['status']);
        self::assertSame('ok', $body['database']);
    }
}
