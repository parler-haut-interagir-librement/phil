<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\PrivacyBundle\Domain\Attribute\PersonalData;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * A member whose phone number and note are encrypted at rest, each under a key of its own.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member')]
final class Member
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public int $id,
        #[ORM\Column]
        #[Encrypted(key: 'member.contact')]
        #[PersonalData('phone')]
        public string $phone,
        #[ORM\Column]
        #[Encrypted(key: 'member.notes')]
        #[PersonalData('note')]
        public string $note,
    ) {
    }
}
