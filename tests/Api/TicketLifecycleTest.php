<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TicketLifecycleTest extends ApiTestCase
{
    #[Test]
    public function createFetchAndListATicket(): void
    {
        $this->postJson('/api/tickets', [
            'subject' => 'Printer down',
            'body' => 'Nothing prints since this morning.',
        ], 'key-lifecycle');

        self::assertSame(202, $this->statusCode());

        $created = $this->jsonBody();
        $id = (string) ($created['id'] ?? '');

        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $id,
        );
        self::assertSame('PENDING', $created['status']);
        self::assertSame('/api/tickets/'.$id, $this->client->getResponse()->headers->get('Location'));

        $this->getJson('/api/tickets/'.$id);

        self::assertSame(200, $this->statusCode());

        $detail = $this->jsonBody();

        self::assertSame($id, $detail['id']);
        self::assertSame('Printer down', $detail['subject']);
        self::assertSame('Nothing prints since this morning.', $detail['body']);
        self::assertSame('PENDING', $detail['status']);
        self::assertNull($detail['classification']);

        $this->getJson('/api/tickets?status=PENDING&page=1&per_page=10');

        self::assertSame(200, $this->statusCode());

        $list = $this->jsonBody();

        self::assertSame(1, $list['total']);
        self::assertSame(1, $list['page']);
        self::assertSame(10, $list['per_page']);

        $items = $list['items'] ?? null;

        self::assertIsArray($items);
        self::assertCount(1, $items);
    }

    #[Test]
    public function unknownTicketReturns404(): void
    {
        $this->getJson('/api/tickets/00000000-0000-4000-8000-000000000000');

        self::assertSame(404, $this->statusCode());
        self::assertSame('Ticket not found.', $this->jsonBody()['error']);
    }

    #[Test]
    public function malformedTicketIdIsRejectedBeforeItReachesTheDatabase(): void
    {
        $this->getJson('/api/tickets/not-a-uuid');

        self::assertSame(404, $this->statusCode());
    }
}
