<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * An entity every tenant shares, with encrypted columns.
 */
#[ORM\Entity]
#[ORM\Table(name: 'shared_note')]
class SharedNote
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Encrypted]
    public string $body = '';

    #[ORM\Column(length: 255)]
    #[Encrypted(key: 'shared.title')]
    public string $title = '';
}
