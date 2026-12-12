<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classification;

use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use App\Domain\ValueObject\TicketContent;
use App\Infrastructure\Classification\RulesClassifier;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RulesClassifierTest extends TestCase
{
    private RulesClassifier $classifier;

    protected function setUp(): void
    {
        $this->classifier = new RulesClassifier();
    }

    #[Test]
    public function detectsAFrenchBillingTicketAsUrgent(): void
    {
        $result = $this->classifier->classify($this->content(
            'Facture',
            "J'ai été prélevé deux fois pour la même commande, c'est urgent.",
        ));

        self::assertSame(Category::Billing, $result->category);
        self::assertSame(Priority::Urgent, $result->priority);
        self::assertSame(Language::French, $result->language);
        self::assertSame('Facture', $result->summary);
    }

    #[Test]
    public function detectsAnEnglishTechnicalTicketAsHigh(): void
    {
        $result = $this->classifier->classify($this->content(
            'Dashboard is broken',
            'The dashboard is broken and I cannot use it. I am blocked.',
        ));

        self::assertSame(Category::TechnicalIssue, $result->category);
        self::assertSame(Priority::High, $result->priority);
        self::assertSame(Language::English, $result->language);
    }

    #[Test]
    public function detectsAFeatureRequestAsLow(): void
    {
        $result = $this->classifier->classify($this->content(
            'Dark mode',
            'The customer would like a dark mode option.',
        ));

        self::assertSame(Category::FeatureRequest, $result->category);
        self::assertSame(Priority::Low, $result->priority);
        self::assertSame(Language::English, $result->language);
    }

    #[Test]
    public function detectsAnArabicAccountAccessTicket(): void
    {
        $result = $this->classifier->classify($this->content(
            'لا أستطيع تسجيل الدخول',
            'كلمة المرور لا تعمل، أرجو المساعدة.',
        ));

        self::assertSame(Category::AccountAccess, $result->category);
        self::assertSame(Priority::High, $result->priority);
        self::assertSame(Language::Arabic, $result->language);
    }

    #[Test]
    public function fallsBackToOtherAndMediumWithoutKeywords(): void
    {
        $result = $this->classifier->classify($this->content(
            'Feedback',
            'Here is some feedback about the service.',
        ));

        self::assertSame(Category::Other, $result->category);
        self::assertSame(Priority::Medium, $result->priority);
        self::assertSame(Language::English, $result->language);
    }

    #[Test]
    public function truncatesTheSummaryToTwoHundredCharacters(): void
    {
        $result = $this->classifier->classify($this->content(
            str_repeat('S', 250),
            'Body.',
        ));

        self::assertSame(200, mb_strlen($result->summary));
        self::assertStringEndsWith('...', $result->summary);
    }

    private function content(string $subject, string $body): TicketContent
    {
        return TicketContent::fromArray(['subject' => $subject, 'body' => $body]);
    }
}
