<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Phil\ActivitypubBundle\Domain\Contract\FollowRequestStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;

/**
 * The follows to approve, in the table `phil_activitypub_follow_requests`.
 */
final readonly class DbalFollowRequestStore implements FollowRequestStore
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    public function hold(Address $local, FollowRequest $request): void
    {
        $this->rows->save(FederationTables::FOLLOW_REQUESTS, $this->key($local, $request->follower->actor), [
            'actor' => $local->value,
            'follower' => $request->follower->actor->value,
            'inbox' => $request->follower->inbox->value,
            'shared_inbox' => $request->follower->sharedInbox?->value,
            'follow_id' => $request->follow->value,
            'asked_at' => Rows::date($request->askedAt),
        ]);
    }

    public function find(Address $local, Address $follower): ?FollowRequest
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.FederationTables::FOLLOW_REQUESTS.' WHERE actor_hash = ? AND follower_hash = ?', array_values($this->key($local, $follower)));

        return false === $row ? null : $this->request($row);
    }

    public function pending(Address $local, int $limit): array
    {
        return array_map($this->request(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM '.FederationTables::FOLLOW_REQUESTS.' WHERE actor_hash = ? ORDER BY asked_at, follower_hash LIMIT '.$limit,
            [FederationTables::hashOf($local->value)],
        ));
    }

    public function remove(Address $local, Address $follower): void
    {
        $this->connection->delete(FederationTables::FOLLOW_REQUESTS, $this->key($local, $follower));
    }

    public function removeFollower(Address $follower): void
    {
        $this->connection->delete(FederationTables::FOLLOW_REQUESTS, ['follower_hash' => FederationTables::hashOf($follower->value)]);
    }

    public function removeAll(Address $local): void
    {
        $this->connection->delete(FederationTables::FOLLOW_REQUESTS, ['actor_hash' => FederationTables::hashOf($local->value)]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function request(array $row): FollowRequest
    {
        return new FollowRequest(
            Rows::address($row, 'follow_id'),
            new Follower(Rows::address($row, 'follower'), Rows::address($row, 'inbox'), Rows::optionalAddress($row, 'shared_inbox')),
            Rows::moment($row, 'asked_at'),
        );
    }

    /**
     * @return array{actor_hash: string, follower_hash: string}
     */
    private function key(Address $local, Address $follower): array
    {
        return ['actor_hash' => FederationTables::hashOf($local->value), 'follower_hash' => FederationTables::hashOf($follower->value)];
    }
}
