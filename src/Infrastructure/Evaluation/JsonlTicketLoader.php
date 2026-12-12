<?php

declare(strict_types=1);

namespace App\Infrastructure\Evaluation;

use App\Application\Evaluation\LabeledTicket;
use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use App\Domain\Exception\InvalidTicket;
use App\Domain\ValueObject\TicketContent;

/**
 * Reads data/eval/tickets.jsonl. Each row is validated before the run starts,
 * so a malformed line fails the command instead of producing partial numbers.
 */
final readonly class JsonlTicketLoader
{
    /**
     * @return list<LabeledTicket>
     */
    public function load(string $path): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('The evaluation dataset "%s" does not exist.', $path));
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if (false === $lines) {
            throw new \RuntimeException(sprintf('The evaluation dataset "%s" could not be read.', $path));
        }

        $tickets = [];
        $seenIds = [];

        foreach ($lines as $index => $line) {
            $lineNumber = $index + 1;

            try {
                $data = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw new \RuntimeException(sprintf('Line %d is not valid JSON: %s', $lineNumber, $exception->getMessage()), 0, $exception);
            }

            if (!is_array($data)) {
                throw new \RuntimeException(sprintf('Line %d must be a JSON object.', $lineNumber));
            }

            $id = $data['id'] ?? null;
            $subject = $data['subject'] ?? null;
            $body = $data['body'] ?? null;
            $categoryValue = $data['category'] ?? null;
            $priorityValue = $data['priority'] ?? null;
            $languageValue = $data['language'] ?? null;

            if (!is_string($id) || '' === $id) {
                throw new \RuntimeException(sprintf('Line %d has no string "id".', $lineNumber));
            }

            if (isset($seenIds[$id])) {
                throw new \RuntimeException(sprintf('Line %d repeats the id "%s".', $lineNumber, $id));
            }

            $seenIds[$id] = true;

            if (!is_string($subject) || !is_string($body)) {
                throw new \RuntimeException(sprintf('Line %d needs string "subject" and "body" fields.', $lineNumber));
            }

            try {
                $content = TicketContent::fromArray(['subject' => $subject, 'body' => $body]);
            } catch (InvalidTicket $exception) {
                throw new \RuntimeException(sprintf('Line %d has an invalid ticket: %s', $lineNumber, $exception->getMessage()), 0, $exception);
            }

            $category = is_string($categoryValue) ? Category::tryFrom($categoryValue) : null;
            $priority = is_string($priorityValue) ? Priority::tryFrom($priorityValue) : null;
            $language = is_string($languageValue) ? Language::tryFrom($languageValue) : null;

            if (null === $category || null === $priority || null === $language) {
                throw new \RuntimeException(sprintf('Line %d has an unknown category, priority or language.', $lineNumber));
            }

            $tickets[] = new LabeledTicket($id, $content, $category, $priority, $language);
        }

        if ([] === $tickets) {
            throw new \RuntimeException(sprintf('The evaluation dataset "%s" is empty.', $path));
        }

        return $tickets;
    }
}
