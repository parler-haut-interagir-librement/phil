<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;

/**
 * The objects published, in the table `phil_activitypub_objects`.
 */
final readonly class DbalObjectStore implements ObjectStore
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    public function save(PublishedObject $object): void
    {
        $this->rows->save(FederationTables::OBJECTS, ['id_hash' => FederationTables::hashOf($object->id->value)], [
            'actor_hash' => FederationTables::hashOf($object->actor->value),
            'object_id' => $object->id->value,
            'actor' => $object->actor->value,
            'document' => json_encode($object->document, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            'listed' => $object->public && !$object->isDeleted() ? 1 : 0,
            'is_public' => $object->public ? 1 : 0,
            'published_at' => Rows::date($object->publishedAt),
            'deleted_at' => $object->deletedAt instanceof DateTimeImmutable ? Rows::date($object->deletedAt) : null,
        ]);
    }

    public function find(Address $id): ?PublishedObject
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.FederationTables::OBJECTS.' WHERE id_hash = ?', [FederationTables::hashOf($id->value)]);

        return false === $row ? null : $this->object($row);
    }

    public function countOf(Address $actor): int
    {
        return Rows::number(['total' => $this->connection->fetchOne('SELECT COUNT(*) FROM '.FederationTables::OBJECTS.' WHERE actor_hash = ? AND listed = 1', [FederationTables::hashOf($actor->value)])], 'total');
    }

    public function page(Address $actor, int $offset, int $limit): array
    {
        return array_map($this->object(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM '.FederationTables::OBJECTS.' WHERE actor_hash = ? AND listed = 1 ORDER BY published_at DESC, id_hash DESC LIMIT '.$limit.' OFFSET '.$offset,
            [FederationTables::hashOf($actor->value)],
        ));
    }

    public function removeAll(Address $actor): void
    {
        $this->connection->delete(FederationTables::OBJECTS, ['actor_hash' => FederationTables::hashOf($actor->value)]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function object(array $row): PublishedObject
    {
        $document = json_decode(Rows::text($row, 'document'), true, flags: \JSON_THROW_ON_ERROR);

        return new PublishedObject(
            Rows::address($row, 'object_id'),
            Rows::address($row, 'actor'),
            \is_array($document) ? $document : [],
            1 === Rows::number($row, 'is_public'),
            Rows::moment($row, 'published_at'),
            null === ($row['deleted_at'] ?? null) ? null : Rows::moment($row, 'deleted_at'),
        );
    }
}
