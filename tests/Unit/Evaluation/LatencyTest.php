<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evaluation;

use App\Application\Evaluation\Latency;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LatencyTest extends TestCase
{
    #[Test]
    public function usesTheNearestRankSoEveryValueIsARealMeasurement(): void
    {
        // Five values: p50 is the 3rd (30), p95 is the 5th (50).
        $values = [50.0, 10.0, 40.0, 20.0, 30.0];

        self::assertSame(30.0, Latency::percentile($values, 50.0));
        self::assertSame(50.0, Latency::percentile($values, 95.0));
    }

    #[Test]
    public function p95OfOneHundredTwentyValuesIsTheOneHundredFourteenth(): void
    {
        $values = array_map(static fn (int $value): float => (float) $value, range(1, 120));

        self::assertSame(60.0, Latency::percentile($values, 50.0));
        self::assertSame(114.0, Latency::percentile($values, 95.0));
    }

    #[Test]
    public function returnsNullWithoutMeasurements(): void
    {
        self::assertNull(Latency::percentile([], 50.0));
    }
}
