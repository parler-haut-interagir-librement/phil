<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Phil\ActivitypubBundle\Domain\Contract\ActorKeyStore;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * The keys of the actors, in the table `phil_activitypub_keys`, the private ones sealed.
 */
final readonly class DbalActorKeyStore implements ActorKeyStore
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
        private KeySeal $seal,
    ) {
        $this->rows = new Rows($connection);
    }

    public function current(Address $actor): ?ActorKey
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.FederationTables::KEYS.' WHERE actor_hash = ? ORDER BY key_number DESC LIMIT 1', [FederationTables::hashOf($actor->value)]);

        if (false === $row) {
            return null;
        }

        $number = Rows::number($row, 'key_number');

        return new ActorKey($actor, $number, Rows::text($row, 'public_pem'), $this->seal->open($this->sealedAs($actor, $number), Rows::text($row, 'sealed_private_pem')));
    }

    public function add(ActorKey $key): bool
    {
        return $this->rows->insert(FederationTables::KEYS, [
            'actor_hash' => FederationTables::hashOf($key->actor->value),
            'key_number' => $key->number,
            'actor' => $key->actor->value,
            'public_pem' => $key->publicPem,
            'sealed_private_pem' => $this->seal->seal($this->sealedAs($key->actor, $key->number), $key->privatePem),
        ]);
    }

    public function removeBefore(Address $actor, int $number): void
    {
        $this->connection->executeStatement(
            'DELETE FROM '.FederationTables::KEYS.' WHERE actor_hash = ? AND key_number < ?',
            [FederationTables::hashOf($actor->value), $number],
            [ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    public function removeAll(Address $actor): void
    {
        $this->connection->delete(FederationTables::KEYS, ['actor_hash' => FederationTables::hashOf($actor->value)]);
    }

    private function sealedAs(Address $actor, int $number): string
    {
        return $actor->value.'#'.$number;
    }
}
