<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classification;

use App\Application\Classification\InvalidLlmOutput;
use App\Application\Classification\OutputValidator;
use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OutputValidatorTest extends TestCase
{
    private OutputValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new OutputValidator();
    }

    #[Test]
    public function acceptsAValidObject(): void
    {
        $result = $this->validator->validate(
            '{"category":"billing","priority":"urgent","language":"fr","summary":"  Double charge.  "}',
        );

        self::assertSame(Category::Billing, $result->category);
        self::assertSame(Priority::Urgent, $result->priority);
        self::assertSame(Language::French, $result->language);
        self::assertSame('Double charge.', $result->summary);
    }

    #[Test]
    public function acceptsOneSurroundingMarkdownFence(): void
    {
        $result = $this->validator->validate(
            "```json\n{\"category\":\"billing\",\"priority\":\"urgent\",\"language\":\"en\",\"summary\":\"Double charge.\"}\n```",
        );

        self::assertSame(Category::Billing, $result->category);
        self::assertSame(Priority::Urgent, $result->priority);
        self::assertSame(Language::English, $result->language);
    }

    #[Test]
    public function rejectsProseAroundAFence(): void
    {
        $this->expectException(InvalidLlmOutput::class);
        $this->expectExceptionMessage('not valid JSON');

        $this->validator->validate(
            "Here is the classification:\n```json\n{\"category\":\"billing\",\"priority\":\"urgent\",\"language\":\"en\",\"summary\":\"Double charge.\"}\n```",
        );
    }

    #[Test]
    public function rejectsInvalidJson(): void
    {
        $this->expectException(InvalidLlmOutput::class);
        $this->expectExceptionMessage('not valid JSON');

        $this->validator->validate('{"category":"billing"');
    }

    #[Test]
    public function rejectsANonObjectResponse(): void
    {
        $this->expectException(InvalidLlmOutput::class);
        $this->expectExceptionMessage('must be a JSON object');

        $this->validator->validate('["billing","urgent","fr","summary"]');
    }

    #[Test]
    public function rejectsAnUnknownCategory(): void
    {
        $this->expectException(InvalidLlmOutput::class);
        $this->expectExceptionMessage('"category" field must be one of');

        $this->validator->validate(
            '{"category":"sales","priority":"high","language":"en","summary":"Out of schema."}',
        );
    }

    #[Test]
    public function rejectsAnUnknownPriority(): void
    {
        $this->expectException(InvalidLlmOutput::class);
        $this->expectExceptionMessage('"priority" field must be one of');

        $this->validator->validate(
            '{"category":"billing","priority":"critical","language":"en","summary":"Out of schema."}',
        );
    }

    #[Test]
    public function rejectsAnUnknownLanguage(): void
    {
        $this->expectException(InvalidLlmOutput::class);
        $this->expectExceptionMessage('"language" field must be one of');

        $this->validator->validate(
            '{"category":"billing","priority":"high","language":"de","summary":"Out of schema."}',
        );
    }

    #[Test]
    public function rejectsAMissingSummary(): void
    {
        $this->expectException(InvalidLlmOutput::class);
        $this->expectExceptionMessage('"summary" field');

        $this->validator->validate('{"category":"billing","priority":"high","language":"en"}');
    }

    #[Test]
    public function rejectsASummaryLongerThanTwoHundredCharacters(): void
    {
        $this->expectException(InvalidLlmOutput::class);
        $this->expectExceptionMessage('at most 200 characters');

        $this->validator->validate(json_encode([
            'category' => 'billing',
            'priority' => 'high',
            'language' => 'en',
            'summary' => str_repeat('a', 201),
        ], JSON_THROW_ON_ERROR));
    }
}
