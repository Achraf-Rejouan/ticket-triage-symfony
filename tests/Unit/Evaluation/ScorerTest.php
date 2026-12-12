<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evaluation;

use App\Application\Evaluation\Scorer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ScorerTest extends TestCase
{
    /**
     * Five tickets over three classes:
     *
     *   truth:  A A B B C
     *   pred:   A B B C C
     *
     * A: TP 1, FN 1, FP 0 -> P 1.000, R 0.500, F1 0.667
     * B: TP 1, FN 1, FP 1 -> P 0.500, R 0.500, F1 0.500
     * C: TP 1, FN 0, FP 1 -> P 0.500, R 1.000, F1 0.667
     */
    #[Test]
    public function computesAccuracyPerClassMetricsAndMacroF1(): void
    {
        $score = Scorer::score(
            'category',
            ['A', 'A', 'B', 'B', 'C'],
            ['A', 'B', 'B', 'C', 'C'],
            ['A', 'B', 'C'],
        );

        self::assertSame(5, $score->total);
        self::assertSame(3, $score->correct);
        self::assertEqualsWithDelta(0.6, $score->accuracy, 1e-9);
        self::assertEqualsWithDelta((2 / 3 + 0.5 + 2 / 3) / 3, $score->macroF1, 1e-9);

        $a = $score->classes['A'];
        self::assertSame(2, $a->support);
        self::assertSame(1, $a->truePositives);
        self::assertSame(0, $a->falsePositives);
        self::assertSame(1, $a->falseNegatives);
        self::assertEqualsWithDelta(1.0, $a->precision, 1e-9);
        self::assertEqualsWithDelta(0.5, $a->recall, 1e-9);
        self::assertEqualsWithDelta(2 / 3, $a->f1, 1e-9);

        $b = $score->classes['B'];
        self::assertSame(1, $b->truePositives);
        self::assertSame(1, $b->falsePositives);
        self::assertSame(1, $b->falseNegatives);
        self::assertEqualsWithDelta(0.5, $b->precision, 1e-9);
        self::assertEqualsWithDelta(0.5, $b->recall, 1e-9);
        self::assertEqualsWithDelta(0.5, $b->f1, 1e-9);

        $c = $score->classes['C'];
        self::assertSame(1, $c->truePositives);
        self::assertSame(1, $c->falsePositives);
        self::assertSame(0, $c->falseNegatives);
        self::assertEqualsWithDelta(0.5, $c->precision, 1e-9);
        self::assertEqualsWithDelta(1.0, $c->recall, 1e-9);
        self::assertEqualsWithDelta(2 / 3, $c->f1, 1e-9);
    }

    #[Test]
    public function countsAMissingPredictionAsAWrongAnswer(): void
    {
        $score = Scorer::score('category', ['A'], [null], ['A']);

        self::assertSame(0, $score->correct);
        self::assertEqualsWithDelta(0.0, $score->accuracy, 1e-9);
        self::assertSame(1, $score->classes['A']->falseNegatives);
        self::assertEqualsWithDelta(0.0, $score->macroF1, 1e-9);
    }

    #[Test]
    public function rejectsADifferentNumberOfPredictions(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Scorer::score('category', ['A', 'B'], ['A'], ['A', 'B']);
    }
}
