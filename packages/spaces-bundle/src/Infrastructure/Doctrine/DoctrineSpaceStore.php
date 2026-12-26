<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Override;
use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Exception\InvalidSpaceState;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;
use Phil\Spaces\SpaceStateCodec;
use Phil\SpacesBundle\Domain\Model\StoredSpace;

/**
 * The spaces in Doctrine, saved by a conditional update on the version read. A save writes its row at once and flushes
 * nothing of the application; a refused one leaves the entity manager open.
 */
final readonly class DoctrineSpaceStore implements SpaceStoreInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws InvalidSpaceState when the row was altered by hand
     */
    #[Override]
    public function find(SpaceRef $space): ?SpaceState
    {
        $stored = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(StoredSpace::class, 's')
            ->where('s.key = :key')
            ->setParameter('key', StoredSpace::keyOf($space))
            ->getQuery()
            // The updates below pass beside the entity the manager may already hold.
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();

        if (!$stored instanceof StoredSpace) {
            return null;
        }

        $state = SpaceStateCodec::decode($stored->document());

        if (!$state->space->equals($space)) {
            throw InvalidSpaceState::because('The stored document belongs to another space.');
        }

        return $state;
    }

    /**
     * @throws InvalidSpace           when the document passes what the codec reads back
     * @throws ConcurrentModification
     */
    #[Override]
    public function save(SpaceState $state, int $expectedVersion): void
    {
        $document = SpaceStateCodec::encode($state);

        if (\strlen($document) > SpaceStateCodec::MAX_BYTES) {
            throw InvalidSpace::because(\sprintf('A space keeps at most %d bytes of choices.', SpaceStateCodec::MAX_BYTES));
        }

        $saved = 0 === $expectedVersion
            ? $this->insert(new StoredSpace($state->space, $state->version, $document))
            : $this->update($state, $document, $expectedVersion);

        if (!$saved) {
            throw ConcurrentModification::because(\sprintf('The space "%s" is no longer at version %d.', $state->space->key(), $expectedVersion));
        }
    }

    #[Override]
    public function remove(SpaceRef $space): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(StoredSpace::class, 's')
            ->where('s.key = :key')
            ->setParameter('key', StoredSpace::keyOf($space))
            ->getQuery()
            ->execute();
    }

    private function insert(StoredSpace $stored): bool
    {
        // The application may have renamed the table on the mapping, as one that prefixes its tables does.
        $table = $this->entityManager->getClassMetadata(StoredSpace::class)->getTableName();

        try {
            // A savepoint inside the application's transaction, which PostgreSQL would abort on the refused INSERT.
            $this->entityManager->getConnection()->transactional(static fn (Connection $connection): int|string => $connection->insert($table, $stored->row()));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private function update(SpaceState $state, string $document, int $expectedVersion): bool
    {
        return 1 === $this->entityManager->createQueryBuilder()
            ->update(StoredSpace::class, 's')
            ->set('s.version', ':version')
            ->set('s.document', ':document')
            ->where('s.key = :key')
            ->andWhere('s.version = :expected')
            ->setParameter('version', $state->version)
            ->setParameter('document', $document)
            ->setParameter('key', StoredSpace::keyOf($state->space))
            ->setParameter('expected', $expectedVersion)
            ->getQuery()
            ->execute();
    }
}
