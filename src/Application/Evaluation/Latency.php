<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/**
 * Nearest-rank percentile: sort the values, then take the value at
 * ceil(p/100 * n) - 1. With 120 tickets, p50 is the 60th value and p95 the
 * 114th. This avoids inventing interpolation between two measurements.
 */
final readonly class Latency
{
    /**
     * @param list<float> $values milliseconds
     */
    public static function percentile(array $values, float $percentile): ?float
    {
        if ([] === $values) {
            return null;
        }

        if ($percentile < 0.0 || $percentile > 100.0) {
            throw new \InvalidArgumentException('A percentile must be between 0 and 100.');
        }

        sort($values);
        $index = (int) ceil($percentile / 100.0 * count($values)) - 1;
        $index = max(0, min($index, count($values) - 1));

        return $values[$index];
    }
}
