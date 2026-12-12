<?php

declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\InvalidTicket;

/**
 * A validated ticket payload.
 *
 * Trimming happens before hashing so that two requests that differ only by
 * surrounding whitespace are treated as the same payload for idempotency.
 */
final readonly class TicketContent
{
    public const int SUBJECT_MAX_LENGTH = 255;
    public const int BODY_MAX_LENGTH = 20000;

    private function __construct(
        public string $subject,
        public string $body,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws InvalidTicket
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            self::stringField($payload, 'subject', self::SUBJECT_MAX_LENGTH),
            self::stringField($payload, 'body', self::BODY_MAX_LENGTH),
        );
    }

    /**
     * Rebuilds the value object from already validated storage. The row was
     * checked on intake, so this does not repeat the validation.
     */
    public static function fromStored(string $subject, string $body): self
    {
        return new self($subject, $body);
    }

    public function hash(): string
    {
        $json = json_encode(
            ['subject' => $this->subject, 'body' => $this->body],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        return hash('sha256', $json);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws InvalidTicket
     */
    private static function stringField(array $payload, string $field, int $maxLength): string
    {
        $value = $payload[$field] ?? null;

        if (!is_string($value)) {
            throw new InvalidTicket(sprintf('"%s" is required and must be a string.', $field));
        }

        $value = trim($value);

        if ('' === $value) {
            throw new InvalidTicket(sprintf('"%s" must not be empty.', $field));
        }

        if (mb_strlen($value) > $maxLength) {
            throw new InvalidTicket(sprintf('"%s" must be at most %d characters.', $field, $maxLength));
        }

        return $value;
    }
}
