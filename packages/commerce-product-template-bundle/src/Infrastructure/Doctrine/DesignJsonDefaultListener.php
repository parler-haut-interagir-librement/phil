<?php

declare(strict_types=1);

namespace Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductDesign;

/**
 * Leaves the print layout of the designs without a database default on MySQL, which refuses one on a JSON column (error
 * 1101) and so refused the table. The entity always writes the column. MariaDB, PostgreSQL and SQLite accept the default
 * and keep it.
 */
final readonly class DesignJsonDefaultListener
{
    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();

        if (ProductDesign::class !== $metadata->getName() || !$event->getObjectManager()->getConnection()->getDatabasePlatform() instanceof MySQLPlatform) {
            return;
        }

        $mapping = $metadata->getFieldMapping('printLayout');
        $options = $mapping->options ?? [];
        unset($options['default']);
        $mapping->options = $options;
    }
}
