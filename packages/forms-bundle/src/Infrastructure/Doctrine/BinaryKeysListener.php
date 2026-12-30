<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\FormsBundle\Domain\Model\AbandonmentCount;
use Phil\FormsBundle\Domain\Model\Attachment;
use Phil\FormsBundle\Domain\Model\ChoiceCount;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;

/**
 * Gives the keys of the bundle's entities the binary collation of MySQL and MariaDB as the ORM loads their metadata, so
 * that the schema it generates, and the migration `doctrine:migrations:diff` writes, compare them byte by byte: the form
 * `Contact` is never found for `contact`, the entries of the person `Ann` are never listed or erased for `ann`, and
 * the places taken by the choice `Yes` are never counted for `yes`. The join columns towards a form take the collation
 * of its identifier. PostgreSQL's default collations are deterministic and SQLite compares bytes: their columns keep the
 * default, and the mapping stays the same for every platform.
 */
final readonly class BinaryKeysListener
{
    /**
     * The fields that compare byte by byte, by entity.
     */
    public const array FIELDS = [
        Form::class => ['id', 'key'],
        Entry::class => ['id', 'locale', 'subject', 'emailDigest', 'sentKey'],
        ChoiceCount::class => ['field', 'choice'],
        AbandonmentCount::class => ['field'],
        Attachment::class => ['id', 'reference'],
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
