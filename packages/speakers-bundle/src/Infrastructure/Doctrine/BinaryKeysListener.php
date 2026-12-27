<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Model\TalkSpeaker;

/**
 * Gives the identifiers and keys of the entities the binary collation of MySQL and MariaDB, so that the schema and its
 * migrations compare them byte by byte: the account `user:Ann` is never `user:ann`, nor the room `Café` the room
 * `cafe`. PostgreSQL and SQLite compare them so already.
 */
final readonly class BinaryKeysListener
{
    /** The fields that compare byte by byte, by entity. */
    public const array FIELDS = [
        AttendeeMessage::class => ['id', 'talk', 'speaker'],
        Feedback::class => ['id', 'talk', 'author'],
        MessageDelivery::class => ['message', 'attendee'],
        Participation::class => ['id', 'event', 'speaker', 'invitation'],
        RoomNote::class => ['event', 'room'],
        Slides::class => ['id', 'talk'],
        Speaker::class => ['id', 'email', 'account'],
        SpeakerEvent::class => ['id'],
        Talk::class => ['id', 'event', 'reference'],
        TalkSpeaker::class => ['talk', 'speaker'],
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
