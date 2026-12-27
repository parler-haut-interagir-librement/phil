<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;

/**
 * The followers, in the table `phil_activitypub_followers`.
 */
final readonly class DbalFollowerStore implements FollowerStore
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    public function add(Address $local, Follower $follower): void
    {
        $this->rows->save(FederationTables::FOLLOWERS, $this->key($local, $follower->actor), [
            'actor' => $local->value,
            'follower' => $follower->actor->value,
            'inbox' => $follower->inbox->value,
            'shared_inbox' => $follower->sharedInbox?->value,
        ]);
    }

    public function remove(Address $local, Address $follower): void
    {
        $this->connection->delete(FederationTables::FOLLOWERS, $this->key($local, $follower));
    }

    public function followersOf(Address $local): array
    {
        return array_map(
            static fn (array $row): Follower => new Follower(Rows::address($row, 'follower'), Rows::address($row, 'inbox'), Rows::optionalAddress($row, 'shared_inbox')),
            $this->connection->fetchAllAssociative('SELECT follower, inbox, shared_inbox FROM '.FederationTables::FOLLOWERS.' WHERE actor_hash = ? ORDER BY follower_hash', [FederationTables::hashOf($local->value)]),
        );
    }

    public function has(Address $local, Address $follower): bool
    {
        return $this->rows->exists(FederationTables::FOLLOWERS, $this->key($local, $follower));
    }

    public function countOf(Address $local): int
    {
        return Rows::number(['total' => $this->connection->fetchOne('SELECT COUNT(*) FROM '.FederationTables::FOLLOWERS.' WHERE actor_hash = ?', [FederationTables::hashOf($local->value)])], 'total');
    }

    public function removeFollower(Address $follower): void
    {
        $this->connection->delete(FederationTables::FOLLOWERS, ['follower_hash' => FederationTables::hashOf($follower->value)]);
    }

    public function removeAll(Address $local): void
    {
        $this->connection->delete(FederationTables::FOLLOWERS, ['actor_hash' => FederationTables::hashOf($local->value)]);
    }

    /**
     * @return array{actor_hash: string, follower_hash: string}
     */
    private function key(Address $local, Address $follower): array
    {
        return ['actor_hash' => FederationTables::hashOf($local->value), 'follower_hash' => FederationTables::hashOf($follower->value)];
    }
}
