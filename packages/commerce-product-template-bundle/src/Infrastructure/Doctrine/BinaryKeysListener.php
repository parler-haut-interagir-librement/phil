<?php

declare(strict_types=1);

namespace Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceProductTemplateBundle\Domain\Model\GroupMember;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductDesign;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductGroup;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductTemplate;

/**
 * Gives the codes of templates and designs, the identifiers of groups and the SKUs of their members the binary collation
 * of MySQL and MariaDB as the ORM loads their metadata, so that the schema it generates, and the migration
 * `doctrine:migrations:diff` writes, compare them byte by byte: the design `naq001` is never drawn on the products of
 * `NAQ001`. PostgreSQL's default collations are deterministic and SQLite compares bytes: their columns keep the default,
 * and the mapping stays the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        ProductTemplate::class => ['code'],
        ProductDesign::class => ['code'],
        ProductGroup::class => ['id', 'design', 'template'],
        GroupMember::class => ['sku', 'groupId'],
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
