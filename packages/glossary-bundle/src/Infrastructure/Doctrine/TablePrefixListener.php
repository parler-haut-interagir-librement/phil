<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Infrastructure\Doctrine;

use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\GlossaryBundle\Domain\Model\Term;

/**
 * Gives the table of the terms the prefix of the configuration: `<prefix>_term`.
 */
final readonly class TablePrefixListener
{
    public const string DEFAULT = 'phil_glossary';

    public function __construct(
        private string $prefix = self::DEFAULT,
    ) {
    }

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();

        if (Term::class === $metadata->getName() && self::DEFAULT !== $this->prefix) {
            $metadata->setPrimaryTable(['name' => $this->prefix.'_term']);
        }
    }
}
