<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * That a message was sent to an attendee: written before the mail goes, so that a message handled twice reaches them
 * once.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class MessageDelivery
{
    public const string TABLE = 'phil_speakers_delivery';

    /**
     * @param string $attendee the SHA-256 of their identifier
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'message_id', length: 36, options: ['fixed' => true])]
        public readonly string $message,
        #[ORM\Id]
        #[ORM\Column(name: 'attendee', length: 64, options: ['fixed' => true])]
        public readonly string $attendee,
        #[ORM\Column(name: 'claimed_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $claimedAt,
    ) {
    }
}
