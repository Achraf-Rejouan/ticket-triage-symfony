<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evaluation;

use App\Application\Evaluation\ConfusionMatrix;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConfusionMatrixTest extends TestCase
{
    #[Test]
    public function countsEveryCellIncludingFailedPredictions(): void
    {
        $matrix = ConfusionMatrix::build(
            ['billing', 'billing', 'technical_issue'],
            ['billing', null, 'billing'],
            ['billing', 'technical_issue'],
        );

        self::assertSame(1, $matrix->count('billing', 'billing'));
        self::assertSame(1, $matrix->count('billing', ConfusionMatrix::FAILED));
        self::assertSame(1, $matrix->count('technical_issue', 'billing'));
        self::assertSame(0, $matrix->count('technical_issue', 'technical_issue'));
        self::assertSame(2, $matrix->rowTotal('billing'));
        self::assertSame(2, $matrix->columnTotal('billing'));
        self::assertSame(1, $matrix->columnTotal(ConfusionMatrix::FAILED));
        self::assertSame(3, $matrix->total());
    }

    #[Test]
    public function columnsPutFailedLast(): void
    {
        $matrix = ConfusionMatrix::build(['billing'], ['billing'], ['billing', 'other']);

        self::assertSame(['billing', 'other', ConfusionMatrix::FAILED], $matrix->columns());
    }
}
