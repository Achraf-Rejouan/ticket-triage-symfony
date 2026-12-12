<?php

declare(strict_types=1);

namespace App\Application\Classification;

/**
 * Removes one Markdown code fence that surrounds the whole answer.
 *
 * Local models sometimes return "```json\n{...}\n```" even when asked for raw
 * JSON. The fence is presentation, not content, so it is removed before the
 * JSON is validated. Prose around the fence is not removed: an answer that
 * contains commentary still fails validation.
 */
final readonly class JsonCodeFence
{
    private function __construct(
        public string $json,
        public bool $wasFenced,
    ) {
    }

    public static function strip(string $content): self
    {
        $trimmed = trim($content);

        if (!str_starts_with($trimmed, '```')) {
            return new self($content, false);
        }

        $firstNewline = strpos($trimmed, "\n");

        if (false === $firstNewline) {
            return new self($content, false);
        }

        $afterOpening = rtrim(substr($trimmed, $firstNewline + 1));

        if (!str_ends_with($afterOpening, '```')) {
            return new self($content, false);
        }

        $json = trim(substr($afterOpening, 0, -3));

        if ('' === $json) {
            return new self($content, false);
        }

        return new self($json, true);
    }
}
