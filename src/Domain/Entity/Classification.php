<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\Enum\Category;
use App\Domain\Enum\ClassificationMethod;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use Doctrine\ORM\Mapping as ORM;

/**
 * The result of classifying a ticket. The ticket id is the primary key, which
 * also guarantees one classification per ticket at the database level.
 */
#[ORM\Entity]
#[ORM\Table(name: 'classifications')]
class Classification
{
    #[ORM\Id]
    #[ORM\OneToOne(inversedBy: 'classification', targetEntity: Ticket::class)]
    #[ORM\JoinColumn(name: 'ticket_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Ticket $ticket;

    #[ORM\Column(type: 'string', length: 30, enumType: Category::class)]
    private Category $category;

    #[ORM\Column(type: 'string', length: 20, enumType: Priority::class)]
    private Priority $priority;

    #[ORM\Column(type: 'string', length: 2, enumType: Language::class)]
    private Language $language;

    #[ORM\Column(length: 200)]
    private string $summary;

    #[ORM\Column(type: 'string', length: 10, enumType: ClassificationMethod::class)]
    private ClassificationMethod $method;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $provider = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $model = null;

    #[ORM\Column]
    private int $attempts;

    #[ORM\Column(name: 'latency_ms', nullable: true)]
    private ?int $latencyMs = null;

    #[ORM\Column(name: 'prompt_tokens', nullable: true)]
    private ?int $promptTokens = null;

    #[ORM\Column(name: 'completion_tokens', nullable: true)]
    private ?int $completionTokens = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Ticket $ticket,
        Category $category,
        Priority $priority,
        Language $language,
        string $summary,
        ClassificationMethod $method,
        int $attempts,
        ?string $provider = null,
        ?string $model = null,
        ?int $latencyMs = null,
        ?int $promptTokens = null,
        ?int $completionTokens = null,
    ) {
        $this->ticket = $ticket;
        $this->category = $category;
        $this->priority = $priority;
        $this->language = $language;
        $this->summary = $summary;
        $this->method = $method;
        $this->provider = $provider;
        $this->model = $model;
        $this->attempts = $attempts;
        $this->latencyMs = $latencyMs;
        $this->promptTokens = $promptTokens;
        $this->completionTokens = $completionTokens;
        $this->createdAt = new \DateTimeImmutable();

        $ticket->setClassification($this);
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function getPriority(): Priority
    {
        return $this->priority;
    }

    public function getLanguage(): Language
    {
        return $this->language;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function getMethod(): ClassificationMethod
    {
        return $this->method;
    }

    public function getProvider(): ?string
    {
        return $this->provider;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getLatencyMs(): ?int
    {
        return $this->latencyMs;
    }

    public function getPromptTokens(): ?int
    {
        return $this->promptTokens;
    }

    public function getCompletionTokens(): ?int
    {
        return $this->completionTokens;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
