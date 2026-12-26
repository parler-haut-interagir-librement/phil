<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\ProposalStatus;
use Phil\BookingBundle\Domain\Repository\TimeProposalRepository;

/**
 * The proposals of times with Doctrine.
 */
final readonly class DoctrineTimeProposalRepository implements TimeProposalRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?TimeProposal
    {
        return $this->entityManager->find(TimeProposal::class, $id);
    }

    #[Override]
    public function save(TimeProposal $proposal): void
    {
        $this->entityManager->persist($proposal);
        $this->entityManager->flush();
    }

    #[Override]
    public function claim(string $id, DateTimeImmutable $now): bool
    {
        $claimed = $this->entityManager->getConnection()->executeStatement(
            'UPDATE '.TimeProposal::TABLE.' SET status = ? WHERE id = ? AND status = ? AND expires_at > ?',
            [ProposalStatus::Accepted->value, $id, ProposalStatus::Open->value, $now],
            [Types::STRING, Types::STRING, Types::STRING, Types::DATETIME_UTC_IMMUTABLE],
        );
        $this->refresh($id);

        return 1 === (int) $claimed;
    }

    #[Override]
    public function reopen(string $id): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE '.TimeProposal::TABLE.' SET status = ? WHERE id = ? AND status = ? AND reservation IS NULL',
            [ProposalStatus::Open->value, $id, ProposalStatus::Accepted->value],
        );
        $this->refresh($id);
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement('DELETE FROM '.TimeProposal::TABLE.' WHERE expires_at < ?', [$before], [Types::DATETIME_UTC_IMMUTABLE]);
    }

    /**
     * Reads again a proposal the unit of work already holds.
     */
    private function refresh(string $id): void
    {
        $proposal = $this->entityManager->getUnitOfWork()->tryGetById($id, TimeProposal::class);

        if ($proposal instanceof TimeProposal && $this->entityManager->isOpen()) {
            $this->entityManager->refresh($proposal);
        }
    }
}
