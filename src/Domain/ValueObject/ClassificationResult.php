<?php

declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;

/**
 * A classification that conforms to the schema in docs/PRD.md section 4.
 * It carries no metadata: the pipeline adds provider, attempts and tokens
 * when it stores the result.
 */
final readonly class ClassificationResult
{
    public function __construct(
        public Category $category,
        public Priority $priority,
        public Language $language,
        public string $summary,
    ) {
    }
}
