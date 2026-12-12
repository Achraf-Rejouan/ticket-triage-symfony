<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/**
 * Precision, recall and F1 for one class. Counts are kept so a reader can
 * reproduce the ratios by hand.
 */
final readonly class ClassScore
{
    public function __construct(
        public string $label,
        public int $support,
        public int $truePositives,
        public int $falsePositives,
        public int $falseNegatives,
        public float $precision,
        public float $recall,
        public float $f1,
    ) {
    }
}
