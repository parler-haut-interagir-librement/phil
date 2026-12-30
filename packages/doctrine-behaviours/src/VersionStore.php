<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Phil\DoctrineBehaviours\Contract\Versionable;
use Phil\DoctrineBehaviours\Version\RecordVersion;

/**
 * The versions of many records of one class at once, by their identifiers: read for an export, deleted with their
 * records, given to a stand-in when their author is erased.
 *
 * The writes are bulk queries, which no listener sees: they run at once, in the transaction of the caller when there
 * is one, then detach the versions the entity manager holds. A name is compared with its length too: `utf8mb4_bin`
 * ignores final spaces, which PHP does not.
 */
final readonly class VersionStore
{
    private const int BATCH = 500;

    public function __construct(
        private EntityManagerInterface $manager,
    ) {
    }

    /**
     * The versions of the records, each record's latest first.
     *
     * @param class-string<Versionable> $class
     * @param list<string>              $subjectIds
     *
     * @return array<string, non-empty-list<RecordVersion>> by identifier; a record without a version is left out
     */
    public function of(string $class, array $subjectIds): array
    {
        $found = [];

        foreach (array_chunk($subjectIds, self::BATCH) as $ids) {
            /** @var list<RecordVersion> $versions */
            $versions = $this->manager->createQueryBuilder()
                ->select('v')
                ->from(RecordVersion::class, 'v')
                ->where('v.subjectTable = :table AND v.subjectId IN (:ids)')
                ->setParameter('table', $this->table($class))
                ->setParameter('ids', $ids)
                ->orderBy('v.number', 'DESC')
                ->getQuery()
                ->getResult();

            foreach ($versions as $version) {
                $found[$version->subjectId()][] = $version;
            }
        }

        return $found;
    }

    /**
     * Deletes every version of the records, and returns how many went.
     *
     * @param class-string<Versionable> $class
     * @param list<string>              $subjectIds
     */
    public function delete(string $class, array $subjectIds): int
    {
        $deleted = 0;

        foreach (array_chunk($subjectIds, self::BATCH) as $ids) {
            $deleted += $this->write($this->manager->createQueryBuilder()
                ->delete(RecordVersion::class, 'v')
                ->where('v.subjectTable = :table AND v.subjectId IN (:ids)')
                ->setParameter('table', $this->table($class))
                ->setParameter('ids', $ids));
        }

        return $deleted;
    }

    /**
     * Names someone else as the author of the versions a person wrote, and returns how many changed.
     *
     * @param class-string<Versionable> $class
     */
    public function reattribute(string $class, string $from, string $to): int
    {
        $this->rename($class, 'updatedBy', $from, $to);

        return $this->rename($class, 'createdBy', $from, $to);
    }

    /**
     * @param class-string<Versionable> $class
     */
    private function rename(string $class, string $field, string $from, string $to): int
    {
        return $this->write($this->manager->createQueryBuilder()
            ->update(RecordVersion::class, 'v')
            ->set('v.'.$field, ':to')
            ->where(\sprintf('v.subjectTable = :table AND v.%1$s = :from AND LENGTH(v.%1$s) = LENGTH(:from)', $field))
            ->setParameter('table', $this->table($class))
            ->setParameter('from', $from)
            ->setParameter('to', $to));
    }

    private function write(QueryBuilder $query): int
    {
        $written = $query->getQuery()->execute();
        Forget::after([$this->manager], [[$this->manager, RecordVersion::class]], static fn (object $entity): bool => $entity instanceof RecordVersion);

        return \is_int($written) ? $written : 0;
    }

    /**
     * @param class-string<Versionable> $class
     */
    private function table(string $class): string
    {
        return $this->manager->getClassMetadata($this->manager->getClassMetadata($class)->rootEntityName)->getTableName();
    }
}
