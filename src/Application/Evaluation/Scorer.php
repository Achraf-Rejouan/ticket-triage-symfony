<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/**
 * Computes accuracy, macro-F1 and per-class precision/recall.
 *
 * A null prediction means "no valid answer". It is kept in the denominator and
 * counts as wrong: the true class gets a false negative, and no predicted class
 * gets a false positive. Tickets are never silently dropped.
 */
final readonly class Scorer
{
    /**
     * @param list<string>      $truth
     * @param list<string|null> $predictions
     * @param list<string>      $labels
     */
    public static function score(string $field, array $truth, array $predictions, array $labels): FieldScore
    {
        if (count($truth) !== count($predictions)) {
            throw new \InvalidArgumentException(sprintf('The "%s" field has %d true labels but %d predictions.', $field, count($truth), count($predictions)));
        }

        if ([] === $labels) {
            throw new \InvalidArgumentException('At least one label is required.');
        }

        /** @var array<string, array{tp: int, fp: int, fn: int, support: int}> $counts */
        $counts = [];

        foreach ($labels as $label) {
            $counts[$label] = ['tp' => 0, 'fp' => 0, 'fn' => 0, 'support' => 0];
        }

        $correct = 0;

        foreach ($truth as $index => $actual) {
            if (!isset($counts[$actual])) {
                throw new \InvalidArgumentException(sprintf('Unknown true label "%s" for field "%s".', $actual, $field));
            }

            ++$counts[$actual]['support'];
            $predicted = $predictions[$index] ?? null;

            if ($predicted === $actual) {
                ++$counts[$actual]['tp'];
                ++$correct;

                continue;
            }

            ++$counts[$actual]['fn'];

            if (null === $predicted) {
                continue;
            }

            if (!isset($counts[$predicted])) {
                throw new \InvalidArgumentException(sprintf('Unknown predicted label "%s" for field "%s".', $predicted, $field));
            }

            ++$counts[$predicted]['fp'];
        }

        $classes = [];
        $f1Sum = 0.0;

        foreach ($labels as $label) {
            $truePositives = $counts[$label]['tp'];
            $falsePositives = $counts[$label]['fp'];
            $falseNegatives = $counts[$label]['fn'];

            $precision = $truePositives + $falsePositives > 0
                ? $truePositives / ($truePositives + $falsePositives)
                : 0.0;
            $recall = $truePositives + $falseNegatives > 0
                ? $truePositives / ($truePositives + $falseNegatives)
                : 0.0;
            $f1 = $precision + $recall > 0
                ? 2 * $precision * $recall / ($precision + $recall)
                : 0.0;

            $classes[$label] = new ClassScore(
                $label,
                $counts[$label]['support'],
                $truePositives,
                $falsePositives,
                $falseNegatives,
                $precision,
                $recall,
                $f1,
            );
            $f1Sum += $f1;
        }

        $total = count($truth);

        return new FieldScore(
            $field,
            $total,
            $correct,
            $total > 0 ? $correct / $total : 0.0,
            $f1Sum / count($labels),
            $classes,
        );
    }
}
