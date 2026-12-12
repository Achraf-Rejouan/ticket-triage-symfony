<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classification;

use App\Application\Classification\JsonCodeFence;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JsonCodeFenceTest extends TestCase
{
    #[Test]
    public function leavesPlainJsonUntouched(): void
    {
        $fence = JsonCodeFence::strip('{"category":"billing"}');

        self::assertSame('{"category":"billing"}', $fence->json);
        self::assertFalse($fence->wasFenced);
    }

    #[Test]
    public function stripsAFenceWithALanguageTag(): void
    {
        $fence = JsonCodeFence::strip("```json\n{\"category\":\"billing\"}\n```\n");

        self::assertSame('{"category":"billing"}', $fence->json);
        self::assertTrue($fence->wasFenced);
    }

    #[Test]
    public function stripsAFenceWithoutALanguageTag(): void
    {
        $fence = JsonCodeFence::strip("```\n{\"category\":\"billing\"}\n```");

        self::assertSame('{"category":"billing"}', $fence->json);
        self::assertTrue($fence->wasFenced);
    }

    #[Test]
    public function keepsProseAroundAFence(): void
    {
        $content = "Here is the answer:\n```json\n{\"category\":\"billing\"}\n```";
        $fence = JsonCodeFence::strip($content);

        self::assertSame($content, $fence->json);
        self::assertFalse($fence->wasFenced);
    }

    #[Test]
    public function keepsAnUnclosedFence(): void
    {
        $content = "```json\n{\"category\":\"billing\"}";
        $fence = JsonCodeFence::strip($content);

        self::assertSame($content, $fence->json);
        self::assertFalse($fence->wasFenced);
    }

    #[Test]
    public function keepsAnEmptyFence(): void
    {
        $content = "```\n```";
        $fence = JsonCodeFence::strip($content);

        self::assertSame($content, $fence->json);
        self::assertFalse($fence->wasFenced);
    }
}
