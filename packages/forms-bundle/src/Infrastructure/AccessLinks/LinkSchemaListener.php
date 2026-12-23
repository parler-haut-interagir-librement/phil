<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\AccessLinks;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\AccessLinks\Dbal\DbalInvitationStore;

/**
 * Adds the tables of `phil/access-links` to the schema the ORM generates, for `doctrine:migrations:diff`; a schema that
 * has them already is left as it is.
 */
final readonly class LinkSchemaListener
{
    public function __construct(
        private DbalInvitationStore $store,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $event->setSchema($this->store->configureSchema($event->getSchema()));
    }
}
