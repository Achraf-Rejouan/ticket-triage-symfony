<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Ticket\TicketFilter;
use App\Application\Ticket\TicketRepository;
use App\Domain\Entity\Ticket;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineTicketRepository implements TicketRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    public function insert(Ticket $ticket): bool
    {
        $entityManager = $this->entityManager();

        try {
            $entityManager->persist($ticket);
            $entityManager->flush();

            return true;
        } catch (UniqueConstraintViolationException) {
            // Doctrine closes the manager when a flush fails, and an aborted
            // PostgreSQL transaction cannot run the follow-up SELECT. Resetting
            // the registry gives the caller a clean manager. The only unique
            // constraints on tickets are the primary key and the idempotency
            // key, and the primary key is random, so this is an idempotency
            // collision.
            $this->registry->resetManager();

            return false;
        }
    }

    public function find(string $id): ?Ticket
    {
        $ticket = $this->entityManager()->find(Ticket::class, $id);

        return $ticket instanceof Ticket ? $ticket : null;
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?Ticket
    {
        $ticket = $this->entityManager()
            ->getRepository(Ticket::class)
            ->findOneBy(['idempotencyKey' => $idempotencyKey]);

        return $ticket instanceof Ticket ? $ticket : null;
    }

    public function save(Ticket $ticket): void
    {
        $entityManager = $this->entityManager();
        $entityManager->persist($ticket);

        $classification = $ticket->getClassification();

        if (null !== $classification) {
            $entityManager->persist($classification);
        }

        $entityManager->flush();
    }

    public function search(TicketFilter $filter): array
    {
        $query = $this->entityManager()
            ->getRepository(Ticket::class)
            ->createQueryBuilder('t')
            ->leftJoin('t.classification', 'c')
            ->addSelect('c')
            ->orderBy('t.createdAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setFirstResult(($filter->page - 1) * $filter->perPage)
            ->setMaxResults($filter->perPage);

        $this->applyFilters($query, $filter);

        return $query->getQuery()->getResult();
    }

    public function count(TicketFilter $filter): int
    {
        $query = $this->entityManager()
            ->getRepository(Ticket::class)
            ->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->leftJoin('t.classification', 'c');

        $this->applyFilters($query, $filter);

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    private function applyFilters(QueryBuilder $query, TicketFilter $filter): void
    {
        if (null !== $filter->status) {
            $query->andWhere('t.status = :status')->setParameter('status', $filter->status->value);
        }

        if (null !== $filter->category) {
            $query->andWhere('c.category = :category')->setParameter('category', $filter->category->value);
        }

        if (null !== $filter->priority) {
            $query->andWhere('c.priority = :priority')->setParameter('priority', $filter->priority->value);
        }
    }

    private function entityManager(): EntityManagerInterface
    {
        $manager = $this->registry->getManager();

        if (!$manager instanceof EntityManagerInterface) {
            throw new \LogicException('The Doctrine ORM entity manager is not available.');
        }

        return $manager;
    }
}
