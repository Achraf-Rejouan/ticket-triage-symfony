<?php

declare(strict_types=1);

namespace App\Application\Classification;

use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use App\Domain\ValueObject\ClassificationResult;

/**
 * Validates the LLM answer against docs/PRD.md section 4. Nothing is stored
 * before it passes through here.
 */
final readonly class OutputValidator
{
    private const int SUMMARY_MAX_LENGTH = 200;

    /**
     * @throws InvalidLlmOutput
     */
    public function validate(string $content): ClassificationResult
    {
        // A surrounding Markdown fence is presentation, not content. Removal is
        // idempotent, so callers that already stripped it can still call this.
        $fence = JsonCodeFence::strip($content);

        try {
            $decoded = json_decode($fence->json, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidLlmOutput('The response is not valid JSON.');
        }

        if (!$decoded instanceof \stdClass) {
            throw new InvalidLlmOutput('The response must be a JSON object.');
        }

        $data = get_object_vars($decoded);

        return new ClassificationResult(
            $this->category($data),
            $this->priority($data),
            $this->language($data),
            $this->summary($data),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function category(array $data): Category
    {
        $value = $data['category'] ?? null;
        $category = is_string($value) ? Category::tryFrom($value) : null;

        if (null === $category) {
            throw new InvalidLlmOutput('The "category" field must be one of: '.implode(', ', array_column(Category::cases(), 'value')).'. Received '.$this->describe($value).'.');
        }

        return $category;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function priority(array $data): Priority
    {
        $value = $data['priority'] ?? null;
        $priority = is_string($value) ? Priority::tryFrom($value) : null;

        if (null === $priority) {
            throw new InvalidLlmOutput('The "priority" field must be one of: '.implode(', ', array_column(Priority::cases(), 'value')).'. Received '.$this->describe($value).'.');
        }

        return $priority;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function language(array $data): Language
    {
        $value = $data['language'] ?? null;
        $language = is_string($value) ? Language::tryFrom($value) : null;

        if (null === $language) {
            throw new InvalidLlmOutput('The "language" field must be one of: '.implode(', ', array_column(Language::cases(), 'value')).'. Received '.$this->describe($value).'.');
        }

        return $language;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function summary(array $data): string
    {
        $value = $data['summary'] ?? null;

        if (!is_string($value)) {
            throw new InvalidLlmOutput('The "summary" field must be a string. Received '.$this->describe($value).'.');
        }

        $summary = trim($value);

        if ('' === $summary) {
            throw new InvalidLlmOutput('The "summary" field must not be empty.');
        }

        if (mb_strlen($summary) > self::SUMMARY_MAX_LENGTH) {
            throw new InvalidLlmOutput(sprintf('The "summary" field must be at most %d characters.', self::SUMMARY_MAX_LENGTH));
        }

        return $summary;
    }

    private function describe(mixed $value): string
    {
        if (!is_scalar($value)) {
            return get_debug_type($value);
        }

        $text = is_string($value) ? $value : (string) $value;

        if (mb_strlen($text) > 80) {
            return '"'.mb_substr($text, 0, 80).'..."';
        }

        return '"'.$text.'"';
    }
}
