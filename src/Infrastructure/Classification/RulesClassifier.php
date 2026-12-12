<?php

declare(strict_types=1);

namespace App\Infrastructure\Classification;

use App\Application\Classification\FallbackClassifier;
use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use App\Domain\ValueObject\ClassificationResult;
use App\Domain\ValueObject\TicketContent;

/**
 * Deterministic keyword baseline. It is deliberately simple: it exists so a
 * ticket is never left without a classification when the LLM is unavailable,
 * and it is the baseline measured in Phase 4. It is not an LLM.
 */
final readonly class RulesClassifier implements FallbackClassifier
{
    /**
     * First matching category wins, in this order.
     *
     * @var array<string, list<string>>
     */
    private const array CATEGORY_KEYWORDS = [
        Category::Billing->value => [
            'facture', 'invoice', 'refund', 'remboursement', 'payment', 'paiement',
            'billing', 'charged', 'prélevé', 'prelevement', 'subscription', 'abonnement',
            'price', 'prix', 'money', 'argent', 'فاتورة', 'استرداد', 'دفع',
        ],
        Category::AccountAccess->value => [
            'login', 'log in', 'sign in', 'password', 'mot de passe', 'connexion',
            'account', 'compte', 'access', 'accès', 'locked', 'bloqué', 'bloque',
            'تسجيل الدخول', 'كلمة المرور', 'حساب',
        ],
        Category::TechnicalIssue->value => [
            'bug', 'error', 'erreur', 'crash', 'plante', 'panne', 'broken',
            'not working', 'ne fonctionne pas', 'down', 'timeout', '500',
            'خطأ', 'عطل', 'لا يعمل',
        ],
        Category::FeatureRequest->value => [
            'feature', 'fonctionnalité', 'fonctionnalite', 'suggestion', 'would like',
            'please add', 'ajouter', 'amélioration', 'amelioration', 'improvement',
            'support for', 'request', 'اقتراح', 'ميزة',
        ],
    ];

    /**
     * @var list<string>
     */
    private const array URGENT_KEYWORDS = [
        'service down', 'est down', 'outage', 'panne', 'production', 'urgent',
        'critique', 'argent perdu', 'money lost', 'charged twice', 'prélevé deux fois',
        'tous les utilisateurs', 'all users', 'عاجل',
    ];

    /**
     * @var list<string>
     */
    private const array HIGH_KEYWORDS = [
        'bloqué', 'bloque', 'blocked', 'impossible', 'cannot', "can't",
        'ne peux pas', 'accès refusé', 'acces refuse', 'access denied', 'locked',
        'لا أستطيع', 'محظور',
    ];

    /**
     * @var list<string>
     */
    private const array LOW_KEYWORDS = [
        'suggestion', 'feature request', 'would like', 'how do i', 'comment ',
        'question', 'est-ce que',
    ];

    public function classify(TicketContent $content): ClassificationResult
    {
        $text = mb_strtolower($content->subject.' '.$content->body);

        return new ClassificationResult(
            $this->category($text),
            $this->priority($text),
            $this->language($text),
            $this->summary($content->subject),
        );
    }

    private function category(string $text): Category
    {
        foreach (self::CATEGORY_KEYWORDS as $value => $keywords) {
            if ($this->matchesAny($text, $keywords)) {
                return Category::from($value);
            }
        }

        return Category::Other;
    }

    private function priority(string $text): Priority
    {
        if ($this->matchesAny($text, self::URGENT_KEYWORDS)) {
            return Priority::Urgent;
        }

        if ($this->matchesAny($text, self::HIGH_KEYWORDS)) {
            return Priority::High;
        }

        if ($this->matchesAny($text, self::LOW_KEYWORDS)) {
            return Priority::Low;
        }

        return Priority::Medium;
    }

    private function language(string $text): Language
    {
        if (1 === preg_match('/\p{Arabic}/u', $text)) {
            return Language::Arabic;
        }

        if (1 === preg_match('/[àâäçéèêëîïôöùûüÿœ]/u', $text)) {
            return Language::French;
        }

        $frenchWords = [
            'bonjour', 'merci', 'je', "j'ai", 'mon', 'ma', 'mes', 'nous',
            'vous', 'pas', 'une', 'des', 'les', 'pour', 'avec', 'est',
            'facture', 'remboursement', 'connexion', 'mot de passe', 'compte',
            'problème', 'probleme', 'panne', 'fonctionne',
        ];

        return $this->matchesAny($text, $frenchWords) ? Language::French : Language::English;
    }

    private function summary(string $subject): string
    {
        $summary = trim($subject);

        if (mb_strlen($summary) <= 200) {
            return $summary;
        }

        return rtrim(mb_substr($summary, 0, 197)).'...';
    }

    /**
     * Whole-word matching, so "blocked" does not match the "locked" keyword
     * and "desktop" does not match the French "des". Unicode lookarounds keep
     * the same logic working for Arabic and accented French.
     *
     * @param list<string> $keywords
     */
    private function matchesAny(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($keyword, '/').'(?![\p{L}\p{N}])/u';

            if (1 === preg_match($pattern, $text)) {
                return true;
            }
        }

        return false;
    }
}
