<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * How many times a form was left after this field was the last one touched. Mapped for the schema; read and written
 * through `AbandonmentCounts`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_form_abandonment')]
final class AbandonmentCount
{
    private function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: Form::class)]
        #[ORM\JoinColumn(name: 'form', nullable: false, onDelete: 'CASCADE')]
        public readonly Form $form,
        #[ORM\Id]
        #[ORM\Column(name: 'field_name', length: 64)]
        public readonly string $field,
        #[ORM\Column(name: 'abandoned')]
        public readonly int $abandoned,
    ) {
    }
}
