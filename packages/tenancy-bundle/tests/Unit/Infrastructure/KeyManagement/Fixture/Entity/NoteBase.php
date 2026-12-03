<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * A mapped superclass with an encrypted column: it has no table of its own, and its column belongs to the entities
 * that extend it.
 */
#[ORM\MappedSuperclass]
abstract class NoteBase
{
    #[ORM\Column(length: 255)]
    #[Encrypted(key: 'note.signature')]
    public string $signature = '';

    #[ORM\Column(length: 255)]
    #[Encrypted(key: 'note.secret')]
    private string $secret = '';

    public function secret(): string
    {
        return $this->secret;
    }
}
