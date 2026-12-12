<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/**
 * Rows are the true labels, columns are the predicted labels plus "failed"
 * for a ticket with no valid answer. The matrix is only built for the
 * category field, as PRD section 9 asks.
 */
final readonly class ConfusionMatrix
{
    public const string FAILED = 'failed';

    /**
     * @param list<string>                      $labels
     * @param array<string, array<string, int>> $cells
     */
    private function __construct(
        public array $labels,
        public array $cells,
    ) {
    }

    /**
     * @param list<string>      $truth
     * @param list<string|null> $predictions
     * @param list<string>      $labels
     */
    public static function build(array $truth, array $predictions, array $labels): self
    {
        if (count($truth) !== count($predictions)) {
            throw new \InvalidArgumentException('The confusion matrix needs one prediction per true label.');
        }

        $columns = [...$labels, self::FAILED];
        $cells = [];

        foreach ($labels as $label) {
            $cells[$label] = array_fill_keys($columns, 0);
        }

        foreach ($truth as $index => $actual) {
            if (!isset($cells[$actual])) {
                throw new \InvalidArgumentException(sprintf('Unknown true label "%s".', $actual));
            }

            // A null (or missing) prediction is its own column: no valid answer.
            $predicted = $predictions[$index] ?? self::FAILED;

            if (!in_array($predicted, $columns, true)) {
                throw new \InvalidArgumentException(sprintf('Unknown predicted label "%s".', $predicted));
            }

            ++$cells[$actual][$predicted];
        }

        return new self($labels, $cells);
    }

    /**
     * @return list<string>
     */
    public function columns(): array
    {
        return [...$this->labels, self::FAILED];
    }

    public function count(string $actual, string $predicted): int
    {
        return $this->cells[$actual][$predicted] ?? 0;
    }

    public function rowTotal(string $actual): int
    {
        return array_sum($this->cells[$actual] ?? []);
    }

    public function columnTotal(string $predicted): int
    {
        $total = 0;

        foreach ($this->cells as $row) {
            $total += $row[$predicted] ?? 0;
        }

        return $total;
    }

    public function total(): int
    {
        return array_sum(array_map($this->rowTotal(...), $this->labels));
    }
}
