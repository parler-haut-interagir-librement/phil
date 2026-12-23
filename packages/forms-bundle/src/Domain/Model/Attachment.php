<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * A file the application attached to an entry. A row without an entry is a file still to delete: it stays until the
 * store has deleted it. Mapped for the schema; read and written through `EntryAttachments`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_form_attachment')]
#[ORM\UniqueConstraint(columns: ['reference'])]
final class Attachment
{
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\ManyToOne(targetEntity: Entry::class)]
        #[ORM\JoinColumn(name: 'entry', nullable: true, onDelete: 'SET NULL')]
        public readonly ?Entry $entry,
        #[ORM\Column(name: 'reference', length: 255)]
        public readonly string $reference,
    ) {
    }
}
