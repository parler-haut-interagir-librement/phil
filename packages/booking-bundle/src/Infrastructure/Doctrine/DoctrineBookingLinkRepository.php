<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Repository\BookingLinkRepository;

/**
 * The private links with Doctrine, their uses counted by SQL alone: the unit of work never writes them back.
 */
final readonly class DoctrineBookingLinkRepository implements BookingLinkRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?BookingLink
    {
        return $this->entityManager->find(BookingLink::class, $id);
    }

    #[Override]
    public function save(BookingLink $link): void
    {
        $this->entityManager->persist($link);
        $this->entityManager->flush();
    }

    #[Override]
    public function ofType(string $type, int $limit = 100): array
    {
        return $this->entityManager->getRepository(BookingLink::class)->findBy(['type' => $type], ['id' => 'DESC'], $limit);
    }

    #[Override]
    public function take(string $id, DateTimeImmutable $now): bool
    {
        $taken = $this->entityManager->getConnection()->executeStatement(
            'UPDATE '.BookingLink::TABLE.' SET uses = uses + 1 WHERE id = ? AND revoked = ? AND uses < max_uses AND expires_at > ?',
            [$id, false, $now],
            [Types::STRING, Types::BOOLEAN, Types::DATETIME_UTC_IMMUTABLE],
        );
        $this->refresh($id);

        return 1 === (int) $taken;
    }

    #[Override]
    public function giveBack(string $id): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE '.BookingLink::TABLE.' SET uses = uses - 1 WHERE id = ? AND uses > 0', [$id]);
        $this->refresh($id);
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement('DELETE FROM '.BookingLink::TABLE.' WHERE expires_at < ?', [$before], [Types::DATETIME_UTC_IMMUTABLE]);
    }

    /**
     * Reads again a link the unit of work already holds.
     */
    private function refresh(string $id): void
    {
        $link = $this->entityManager->getUnitOfWork()->tryGetById($id, BookingLink::class);

        if ($link instanceof BookingLink && $this->entityManager->isOpen()) {
            $this->entityManager->refresh($link);
        }
    }
}
