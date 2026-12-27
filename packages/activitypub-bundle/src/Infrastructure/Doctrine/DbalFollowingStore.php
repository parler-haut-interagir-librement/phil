<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Phil\ActivitypubBundle\Domain\Contract\FollowingStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Following;

/**
 * The actors followed, in the table `phil_activitypub_following`.
 */
final readonly class DbalFollowingStore implements FollowingStore
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    public function save(Following $following): void
    {
        $this->rows->save(FederationTables::FOLLOWING, $this->key($following->local, $following->remote), [
            'follow_hash' => FederationTables::hashOf($following->follow->value),
            'actor' => $following->local->value,
            'remote' => $following->remote->value,
            'inbox' => $following->inbox->value,
            'follow_id' => $following->follow->value,
            'accepted' => $following->accepted ? 1 : 0,
        ]);
    }

    public function find(Address $local, Address $remote): ?Following
    {
        return $this->rows('actor_hash = ? AND remote_hash = ?', array_values($this->key($local, $remote)))[0] ?? null;
    }

    public function byFollow(Address $follow): ?Following
    {
        return $this->rows('follow_hash = ?', [FederationTables::hashOf($follow->value)])[0] ?? null;
    }

    public function followedBy(Address $local): array
    {
        return $this->rows('actor_hash = ?', [FederationTables::hashOf($local->value)]);
    }

    public function remove(Address $local, Address $remote): void
    {
        $this->connection->delete(FederationTables::FOLLOWING, $this->key($local, $remote));
    }

    public function removeRemote(Address $remote): void
    {
        $this->connection->delete(FederationTables::FOLLOWING, ['remote_hash' => FederationTables::hashOf($remote->value)]);
    }

    public function removeAll(Address $local): void
    {
        $this->connection->delete(FederationTables::FOLLOWING, ['actor_hash' => FederationTables::hashOf($local->value)]);
    }

    /**
     * @param list<string> $parameters
     *
     * @return list<Following>
     */
    private function rows(string $where, array $parameters): array
    {
        return array_map(
            static fn (array $row): Following => new Following(Rows::address($row, 'follow_id'), Rows::address($row, 'actor'), Rows::address($row, 'remote'), Rows::address($row, 'inbox'), 1 === Rows::number($row, 'accepted')),
            $this->connection->fetchAllAssociative('SELECT * FROM '.FederationTables::FOLLOWING.' WHERE '.$where, $parameters),
        );
    }

    /**
     * @return array{actor_hash: string, remote_hash: string}
     */
    private function key(Address $local, Address $remote): array
    {
        return ['actor_hash' => FederationTables::hashOf($local->value), 'remote_hash' => FederationTables::hashOf($remote->value)];
    }
}
