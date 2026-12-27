<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure\Doctrine;

use Override;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineFeedbackRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineMessageRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineParticipationRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerEventRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineTalkRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\HeldRows;
use Phil\SpeakersBundle\Tests\Unit\Fixture\RepositoryContract;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Uid\Uuid;

/**
 * The repositories on SQLite.
 */
#[CoversClass(DoctrineSpeakerRepository::class)]
#[CoversClass(DoctrineSpeakerEventRepository::class)]
#[CoversClass(DoctrineParticipationRepository::class)]
#[CoversClass(DoctrineTalkRepository::class)]
#[CoversClass(DoctrineFeedbackRepository::class)]
#[CoversClass(DoctrineMessageRepository::class)]
#[CoversClass(HeldRows::class)]
final class RepositoriesTest extends RepositoryContract
{
    public function testTheTablesTheApplicationRenames(): void
    {
        foreach ([AttendeeMessage::class, MessageDelivery::class] as $class) {
            $metadata = $this->world->entityManager->getClassMetadata($class);
            $renamed = 'app_'.$metadata->getTableName();
            $this->world->connection->executeStatement('ALTER TABLE '.$metadata->getTableName().' RENAME TO '.$renamed);
            $metadata->setPrimaryTable(['name' => $renamed]);
        }

        $rows = $this->world->messageRows;
        $talk = $this->world->talk()->id;
        $now = $this->world->clock->now();
        $message = new AttendeeMessage(Uuid::v7()->toRfc4122(), $talk, $this->world->speaker()->id, 'Hello', 'Come early.', $now);
        self::assertTrue($rows->add($message, 5));
        self::assertTrue($rows->claim($message->id, 'zoe', $now));
        self::assertFalse($rows->claim($message->id, 'zoe', $now));
        $rows->release($message->id, 'zoe');
        self::assertTrue($rows->claim($message->id, 'zoe', $now));
        self::assertSame([$talk => 1], $rows->counts([$talk]));
        self::assertTrue($rows->remove($message->id));
        self::assertSame([0, 0], [$this->world->count('app_phil_speakers_message'), $this->world->count('app_phil_speakers_delivery')]);
    }

    #[Override]
    protected function world(): World
    {
        return World::inMemory();
    }
}
