<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/**
 * All metrics for one label field (category, priority or language).
 */
final readonly class FieldScore
{
    /**
     * @param array<string, ClassScore> $classes in label order
     */
    public function __construct(
        public string $field,
        public int $total,
        public int $correct,
        public float $accuracy,
        public float $macroF1,
        public array $classes,
    ) {
    }
}
