<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Override;
use Phil\MenuBuilderUi\Domain\Exception\MenuConflict;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use Phil\MenuBuilderUi\Domain\Repository\OutlineRepository;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;

/**
 * The outlines with Doctrine. A write is one statement on the revision it replaces, in its own transaction: of two
 * people who save at once, one is told, and the entity manager stays open.
 */
final readonly class DoctrineOutlineRepository implements OutlineRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $menu): ?StoredOutline
    {
        $stored = $this->entityManager
            ->createQuery(\sprintf('SELECT o FROM %s o WHERE o.menu = :menu', StoredOutline::class))
            ->setParameter('menu', $menu)
            // The writes go around the entity manager, which could hold the row as it was.
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();

        return $stored instanceof StoredOutline ? $stored : null;
    }

    #[Override]
    public function write(string $menu, ?MenuOutline $outline, int $revision, DateTimeImmutable $at): int
    {
        $values = [
            'outline' => $outline?->toJson(),
            'revision' => $revision + 1,
            'updated_at' => $at->setTimezone(new DateTimeZone('UTC')),
        ];
        $types = ['updated_at' => Types::DATETIME_IMMUTABLE];
        $connection = $this->entityManager->getConnection();
        $table = $this->entityManager->getClassMetadata(StoredOutline::class)->getTableName();

        try {
            $written = $connection->transactional(static fn (): int|string => 0 === $revision
                ? $connection->insert($table, ['menu' => $menu, ...$values], $types)
                : $connection->update($table, $values, ['menu' => $menu, 'revision' => $revision], $types));
        } catch (UniqueConstraintViolationException) {
            throw MenuConflict::on($menu);
        }

        return 1 === (int) $written ? $revision + 1 : throw MenuConflict::on($menu);
    }
}
