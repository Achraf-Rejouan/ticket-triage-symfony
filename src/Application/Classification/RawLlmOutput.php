<?php

declare(strict_types=1);

namespace App\Application\Classification;

/**
 * The raw answer of one LLM call, plus the metadata the provider reported.
 * The content is untrusted until the OutputValidator accepts it.
 */
final readonly class RawLlmOutput
{
    public function __construct(
        public string $content,
        public string $provider,
        public string $model,
        public ?int $promptTokens = null,
        public ?int $completionTokens = null,
    ) {
    }
}
