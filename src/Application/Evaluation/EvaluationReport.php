<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/**
 * The data needed to render one evaluation report. It is a plain value object
 * so the markdown writer has no query or classification logic of its own.
 */
final readonly class EvaluationReport
{
    public function __construct(
        public string $provider,
        public string $command,
        public string $date,
        public string $commit,
        public string $datasetPath,
        public string $datasetSha256,
        public int $datasetSize,
        public int $tickets,
        public ?int $limit,
        public string $model,
        public string $modelParameters,
        public string $modelQuantization,
        public string $endpoint,
        public string $requestTimeout,
        public string $phpVersion,
        public string $environment,
        public FieldScore $category,
        public FieldScore $priority,
        public FieldScore $language,
        public ConfusionMatrix $confusionMatrix,
        public RunResult $run,
    ) {
    }
}
