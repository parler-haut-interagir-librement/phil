<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\ContentExpiry\Dbal\DbalExpiryStore;

/**
 * Adds the table of the records to the schema of the tests; an application adds it in a migration.
 */
final readonly class ExpirySchema
{
    public function __construct(private DbalExpiryStore $store)
    {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $event->setSchema($this->store->configureSchema($event->getSchema()));
    }
}
