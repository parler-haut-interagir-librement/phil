<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;

/**
 * The ideas in Doctrine: each write is flushed before the method returns, the listings sort in SQL on the indexed
 * columns, the supports of a status or a merge change by bulk updates, a support is added by an insert the key lets
 * through once, and a consultation closes by a conditional update that the database lets through once. A member is
 * compared with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineIdeaRepository implements IdeaRepositoryInterface
{
    /** The most members one delete names when supports move. */
    public const int BATCH = 200;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?Idea
    {
        return $this->entityManager->find(Idea::class, $id);
    }

    #[Override]
    public function save(Idea $idea): void
    {
        $this->entityManager->persist($idea);
        $this->entityManager->flush();
    }

    #[Override]
    public function change(string $id, callable $change): ?Idea
    {
        return $this->entityManager->wrapInTransaction(function () use ($id, $change): ?Idea {
            $this->entityManager->flush();
            // Takes the row until the commit, on SQLite too, which has no FOR UPDATE. It comes before any read: under
            // REPEATABLE READ, MySQL would otherwise count the supports in a view older than the lock.
            $this->entityManager->createQueryBuilder()
                ->update(Idea::class, 'i')
                ->set('i.supports', 'i.supports')
                ->where('i.id = :id')
                ->setParameter('id', $id)
                ->getQuery()
                ->execute();

            /** @var ?Idea $idea */
            $idea = $this->ideas()
                ->where('i.id = :id')
                ->setParameter('id', $id)
                ->getQuery()
                ->setHint(Query::HINT_REFRESH, true)
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getOneOrNullResult();

            if ($idea instanceof Idea) {
                $change($idea);
            }

            return $idea;
        });
    }

    #[Override]
    public function remove(Idea $idea): void
    {
        $this->entityManager->wrapInTransaction(function () use ($idea): void {
            $this->deleteWhere(Support::class, 'ideaId', $idea->id());
            $this->deleteWhere(IdeaUpdate::class, 'ideaId', $idea->id());
            $this->entityManager->remove($idea);
        });
    }

    #[Override]
    public function list(string $board, IdeaSort $sort, ?array $statuses, int $limit, int $offset): array
    {
        $query = $this->ideas()
            ->where('i.board = :board')
            ->andWhere('i.mergedInto IS NULL')
            ->setParameter('board', $board);

        if (null !== $statuses) {
            $query->andWhere('i.status IN (:statuses)')->setParameter('statuses', $statuses);
        }

        $column = match ($sort) {
            IdeaSort::Hot => 'i.hotKey',
            IdeaSort::Top => 'i.supports',
            IdeaSort::New => null,
            IdeaSort::Active => 'i.lastActivityAt',
        };

        if (null !== $column) {
            $query->orderBy($column, 'DESC');
        }

        /** @var list<Idea> */
        return $query
            ->addOrderBy('i.createdAt', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function awaitingResponse(string $board, int $limit, int $offset): array
    {
        /** @var list<Idea> */
        return $this->ideas()
            ->where('i.board = :board')
            ->andWhere('i.mergedInto IS NULL')
            ->andWhere('i.thresholdReachedAt IS NOT NULL')
            ->andWhere('i.respondedAt IS NULL')
            ->setParameter('board', $board)
            ->orderBy('i.thresholdReachedAt')
            ->addOrderBy('i.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function staleKeys(int $limit): array
    {
        /** @var list<Idea> */
        return $this->ideas()
            ->where('i.keyRefreshedAt < i.keyRefreshUntil')
            ->orderBy('i.keyRefreshedAt')
            ->addOrderBy('i.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countMergedInto(string $ideaId): int
    {
        return $this->count(Idea::class, 'x.id', 'x.mergedInto = :idea', ['idea' => $ideaId]);
    }

    #[Override]
    public function retarget(string $fromIdeaId, string $toIdeaId): int
    {
        $this->entityManager->flush();
        $moved = $this->update(Idea::class, 'mergedInto', $fromIdeaId, $toIdeaId);
        $this->refreshLoaded(Idea::class);

        return $moved;
    }

    #[Override]
    public function support(string $ideaId, string $member): ?Support
    {
        $support = $this->entityManager->find(Support::class, ['ideaId' => $ideaId, 'member' => $member]);

        return $support?->member() === $member ? $support : null;
    }

    #[Override]
    public function saveSupport(Support $support): bool
    {
        $connection = $this->entityManager->getConnection();

        // An insert that the key lets through once, so that two requests that support the same idea at once neither
        // fail nor close the entity manager: the second is told that the member already supports it.
        try {
            return 1 === $connection->executeStatement(
                self::insertSupport($connection->getDatabasePlatform(), $this->entityManager->getClassMetadata(Support::class)->getTableName()),
                [$support->ideaId(), $support->member(), $support->board(), $support->createdAt(), $support->isActive()],
                [Types::STRING, Types::STRING, Types::STRING, Types::DATETIME_UTC_IMMUTABLE, Types::BOOLEAN],
            );
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /**
     * The insert of a support that does nothing when the member already supports the idea: `ON CONFLICT DO NOTHING` on
     * PostgreSQL, `INSERT IGNORE` on MySQL and MariaDB, `INSERT OR IGNORE` on SQLite; elsewhere a plain insert, whose
     * conflict is caught.
     */
    public static function insertSupport(AbstractPlatform $platform, string $table): string
    {
        $values = $table.' (idea_id, member, board, created_at, active) VALUES (?, ?, ?, ?, ?)';

        return match (true) {
            $platform instanceof PostgreSQLPlatform => 'INSERT INTO '.$values.' ON CONFLICT (idea_id, member) DO NOTHING',
            $platform instanceof AbstractMySQLPlatform => 'INSERT IGNORE INTO '.$values,
            $platform instanceof SQLitePlatform => 'INSERT OR IGNORE INTO '.$values,
            default => 'INSERT INTO '.$values,
        };
    }

    #[Override]
    public function removeSupport(Support $support): void
    {
        $this->entityManager->remove($support);
        $this->entityManager->flush();
    }

    #[Override]
    public function countSupports(string $ideaId): int
    {
        return $this->count(Support::class, 'x.member', 'x.ideaId = :idea', ['idea' => $ideaId]);
    }

    #[Override]
    public function countActiveSupportsBy(string $member, string $board): int
    {
        return $this->count(Support::class, 'x.ideaId', 'x.member = :member AND LENGTH(x.member) = LENGTH(:member) AND x.board = :board AND x.active = :active', ['member' => $member, 'board' => $board, 'active' => true]);
    }

    #[Override]
    public function activateSupports(string $ideaId, bool $active): int
    {
        $this->entityManager->flush();
        $changed = $this->entityManager->createQueryBuilder()
            ->update(Support::class, 's')
            ->set('s.active', ':active')
            ->where('s.ideaId = :idea')
            ->andWhere('s.active <> :active')
            ->setParameter('active', $active)
            ->setParameter('idea', $ideaId)
            ->getQuery()
            ->execute();
        $this->refreshLoaded(Support::class);

        return \is_int($changed) ? $changed : 0;
    }

    #[Override]
    public function moveSupports(string $fromIdeaId, string $toIdeaId, string $toAuthor, bool $active): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($fromIdeaId, $toIdeaId, $toAuthor, $active): int {
            $this->entityManager->flush();

            /** @var list<string> $present */
            $present = $this->entityManager->createQueryBuilder()
                ->select('s.member')
                ->from(Support::class, 's')
                ->where('s.ideaId = :to')
                ->setParameter('to', $toIdeaId)
                ->getQuery()
                ->getSingleColumnResult();

            foreach (array_chunk($present, self::BATCH) as $members) {
                $this->entityManager->createQueryBuilder()
                    ->delete(Support::class, 's')
                    ->where('s.ideaId = :from')
                    ->andWhere('s.member IN (:members)')
                    ->setParameter('from', $fromIdeaId)
                    ->setParameter('members', $members)
                    ->getQuery()
                    ->execute();
            }

            $this->entityManager->createQueryBuilder()
                ->delete(Support::class, 's')
                ->where('s.ideaId = :from')
                ->andWhere('s.member = :author AND LENGTH(s.member) = LENGTH(:author)')
                ->setParameter('from', $fromIdeaId)
                ->setParameter('author', $toAuthor)
                ->getQuery()
                ->execute();

            $moved = $this->entityManager->createQueryBuilder()
                ->update(Support::class, 's')
                ->set('s.ideaId', ':to')
                ->set('s.active', ':active')
                ->where('s.ideaId = :from')
                ->setParameter('to', $toIdeaId)
                ->setParameter('active', $active)
                ->setParameter('from', $fromIdeaId)
                ->getQuery()
                ->execute();
            $this->detachLoaded(Support::class);

            return \is_int($moved) ? $moved : 0;
        });
    }

    #[Override]
    public function supportedAmong(string $member, array $ideaIds): array
    {
        if ([] === $ideaIds) {
            return [];
        }

        /** @var list<string> $supported */
        $supported = $this->entityManager->createQueryBuilder()
            ->select('s.ideaId')
            ->from(Support::class, 's')
            ->where('s.member = :member AND LENGTH(s.member) = LENGTH(:member)')
            ->andWhere('s.ideaId IN (:ideas)')
            ->setParameter('member', $member)
            ->setParameter('ideas', $ideaIds)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_intersect($ideaIds, $supported));
    }

    #[Override]
    public function supportsBy(string $member, int $limit): array
    {
        /** @var list<Support> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Support::class, 's')
            ->where('s.member = :member AND LENGTH(s.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->orderBy('s.createdAt')
            ->addOrderBy('s.ideaId')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function ideasBy(string $author, int $limit, ?string $after = null): array
    {
        /** @var list<Idea> */
        return $this->entityManager->createQueryBuilder()
            ->select('i')
            ->from(Idea::class, 'i')
            ->where('i.author = :member AND LENGTH(i.author) = LENGTH(:member)')
            ->andWhere('i.id > :after')
            ->setParameter('member', $author)
            ->setParameter('after', $after ?? '')
            ->orderBy('i.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function supportsAfter(string $member, int $limit, ?string $after = null): array
    {
        /** @var list<Support> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Support::class, 's')
            ->where('s.member = :member AND LENGTH(s.member) = LENGTH(:member)')
            ->andWhere('s.ideaId > :after')
            ->setParameter('member', $member)
            ->setParameter('after', $after ?? '')
            ->orderBy('s.ideaId')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function updatesBy(string $author, int $limit, ?string $after = null): array
    {
        /** @var list<IdeaUpdate> */
        return $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(IdeaUpdate::class, 'u')
            ->where('u.author = :member AND LENGTH(u.author) = LENGTH(:member)')
            ->andWhere('u.id > :after')
            ->setParameter('member', $author)
            ->setParameter('after', $after ?? '')
            ->orderBy('u.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function consultationsBy(string $member, int $limit, ?string $after = null): array
    {
        /** @var list<Consultation> */
        return $this->consultations()
            ->where('(c.openedBy = :member AND LENGTH(c.openedBy) = LENGTH(:member)) OR (c.closedBy = :member AND LENGTH(c.closedBy) = LENGTH(:member))')
            ->andWhere('c.id > :after')
            ->setParameter('member', $member)
            ->setParameter('after', $after ?? '')
            ->orderBy('c.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function removeSupports(array $supports): void
    {
        foreach ($supports as $support) {
            $this->entityManager->remove($support);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function saveUpdate(IdeaUpdate $update): void
    {
        $this->entityManager->persist($update);
        $this->entityManager->flush();
    }

    #[Override]
    public function updatesOf(string $ideaId, int $limit, int $offset): array
    {
        /** @var list<IdeaUpdate> */
        return $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(IdeaUpdate::class, 'u')
            ->where('u.ideaId = :idea')
            ->setParameter('idea', $ideaId)
            ->orderBy('u.createdAt')
            ->addOrderBy('u.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function findConsultation(string $id): ?Consultation
    {
        return $this->entityManager->find(Consultation::class, $id);
    }

    #[Override]
    public function saveConsultation(Consultation $consultation): void
    {
        $this->entityManager->persist($consultation);
        $this->entityManager->flush();
    }

    #[Override]
    public function closeConsultation(string $id, ConsultationResult $result, ?string $closedBy, DateTimeImmutable $at): bool
    {
        $this->entityManager->flush();
        $closed = $this->entityManager->createQueryBuilder()
            ->update(Consultation::class, 'c')
            ->set('c.result', ':result')
            ->set('c.closedBy', ':by')
            ->set('c.closedAt', ':at')
            ->where('c.id = :id')
            ->andWhere('c.closedAt IS NULL')
            ->setParameter('result', $result->toArray(), 'json')
            ->setParameter('by', $closedBy)
            ->setParameter('at', $at, 'datetime_utc_immutable')
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
        $this->refreshLoaded(Consultation::class);

        return 1 === $closed;
    }

    #[Override]
    public function openConsultations(string $board, int $limit): array
    {
        /** @var list<Consultation> */
        return $this->consultations()
            ->where('c.board = :board')
            ->andWhere('c.closedAt IS NULL')
            ->setParameter('board', $board)
            ->orderBy('c.openedAt')
            ->addOrderBy('c.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function dueConsultations(DateTimeImmutable $now, int $limit): array
    {
        /** @var list<Consultation> */
        return $this->consultations()
            ->where('c.closedAt IS NULL')
            ->andWhere('c.closesAt <= :now')
            ->setParameter('now', $now, 'datetime_utc_immutable')
            ->orderBy('c.closesAt')
            ->addOrderBy('c.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function reassign(string $member, string $replacement): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($member, $replacement): int {
            $this->entityManager->flush();
            $changed = $this->update(Idea::class, 'author', $member, $replacement)
                + $this->update(Idea::class, 'respondedBy', $member, $replacement)
                + $this->update(IdeaUpdate::class, 'author', $member, $replacement)
                + $this->update(Consultation::class, 'openedBy', $member, $replacement)
                + $this->update(Consultation::class, 'closedBy', $member, $replacement);
            $this->entityManager->clear();

            return $changed;
        });
    }

    private function ideas(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('i')->from(Idea::class, 'i');
    }

    private function consultations(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('c')->from(Consultation::class, 'c');
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $parameters
     */
    private function count(string $class, string $column, string $where, array $parameters): int
    {
        $query = $this->entityManager->createQueryBuilder()->select(\sprintf('COUNT(%s)', $column))->from($class, 'x')->where($where);

        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * Reloads the rows of a class the unit of work holds, after a bulk update changed them behind it.
     *
     * @param class-string $class
     */
    private function refreshLoaded(string $class): void
    {
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[$class] ?? [] as $entity) {
            $this->entityManager->refresh($entity);
        }
    }

    /**
     * Forgets the rows of a class the unit of work holds, after a bulk update changed their identifiers or deleted them.
     *
     * @param class-string $class
     */
    private function detachLoaded(string $class): void
    {
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[$class] ?? [] as $entity) {
            $this->entityManager->detach($entity);
        }
    }

    /**
     * @param class-string $class
     */
    private function deleteWhere(string $class, string $field, string $value): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete($class, 'x')
            ->where(\sprintf('x.%s = :value', $field))
            ->setParameter('value', $value)
            ->getQuery()
            ->execute();
    }

    /**
     * @param class-string $class
     */
    private function update(string $class, string $field, string $from, string $to): int
    {
        $changed = $this->entityManager->createQueryBuilder()
            ->update($class, 'x')
            ->set(\sprintf('x.%s', $field), ':to')
            ->where(\sprintf('x.%1$s = :from AND LENGTH(x.%1$s) = LENGTH(:from)', $field))
            ->setParameter('to', $to)
            ->setParameter('from', $from)
            ->getQuery()
            ->execute();

        return \is_int($changed) ? $changed : 0;
    }
}
