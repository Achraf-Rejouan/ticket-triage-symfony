<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\Enum\ClassificationMethod;
use App\Domain\Enum\TicketStatus;
use App\Domain\ValueObject\TicketContent;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tickets')]
class Ticket
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'idempotency_key', length: 255, unique: true)]
    private string $idempotencyKey;

    #[ORM\Column(name: 'payload_hash', length: 64)]
    private string $payloadHash;

    #[ORM\Column(length: 255)]
    private string $subject;

    #[ORM\Column(type: 'text')]
    private string $body;

    #[ORM\Column(type: 'string', length: 20, enumType: TicketStatus::class)]
    private TicketStatus $status;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\OneToOne(mappedBy: 'ticket', targetEntity: Classification::class)]
    private ?Classification $classification = null;

    public function __construct(string $idempotencyKey, TicketContent $content)
    {
        $this->id = self::generateUuid();
        $this->idempotencyKey = $idempotencyKey;
        $this->payloadHash = $content->hash();
        $this->subject = $content->subject;
        $this->body = $content->body;
        $this->status = TicketStatus::Pending;

        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getIdempotencyKey(): string
    {
        return $this->idempotencyKey;
    }

    public function getPayloadHash(): string
    {
        return $this->payloadHash;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getStatus(): TicketStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getClassification(): ?Classification
    {
        return $this->classification;
    }

    public function setClassification(Classification $classification): void
    {
        $this->classification = $classification;
    }

    public function markClassified(ClassificationMethod $method): void
    {
        $this->transitionTo(
            ClassificationMethod::Llm === $method ? TicketStatus::Classified : TicketStatus::Fallback,
        );
    }

    public function markFailed(): void
    {
        $this->transitionTo(TicketStatus::Failed);
    }

    private function transitionTo(TicketStatus $status): void
    {
        if (TicketStatus::Pending !== $this->status) {
            throw new \DomainException(sprintf('Ticket %s cannot move from %s to %s.', $this->id, $this->status->value, $status->value));
        }

        $this->status = $status;
        $this->updatedAt = new \DateTimeImmutable();
    }

    private static function generateUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr(\ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = \chr(\ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
