<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;

/**
 * Gives the identifiers of the bundle's entities the binary collation of MySQL and MariaDB as the ORM loads their
 * metadata, so that the schema it generates, and the migration `doctrine:migrations:diff` writes, compare them byte by
 * byte: the memberships of `Ann` never serve `ann`, and the order `A-1` never renews or closes what the order `a-1`
 * paid. PostgreSQL's default collations are deterministic and SQLite compares bytes: their columns keep the default,
 * and the mapping stays the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields compared byte by byte, by entity.
     */
    public const array FIELDS = [
        AttachedMember::class => ['member'],
        Membership::class => ['member', 'sourceReference'],
        MembershipUse::class => ['usage', 'beneficiary'],
    ];

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        $fields = self::FIELDS[$metadata->getName()] ?? [];

        if ([] === $fields || !$event->getObjectManager()->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return;
        }

        foreach ($fields as $field) {
            $mapping = $metadata->getFieldMapping($field);
            $mapping->options = [...$mapping->options ?? [], 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin'];
        }
    }
}
