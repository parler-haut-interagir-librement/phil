<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Integration;

use Override;
use Phil\SpeakersBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineFeedbackRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineMessageRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineParticipationRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerEventRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineTalkRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\HeldRows;
use Phil\SpeakersBundle\Infrastructure\Doctrine\InvitationSchemaListener;
use Phil\SpeakersBundle\Infrastructure\Doctrine\LockedRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineSpeakerRepository::class)]
#[CoversClass(DoctrineSpeakerEventRepository::class)]
#[CoversClass(DoctrineParticipationRepository::class)]
#[CoversClass(DoctrineTalkRepository::class)]
#[CoversClass(DoctrineFeedbackRepository::class)]
#[CoversClass(DoctrineMessageRepository::class)]
#[CoversClass(HeldRows::class)]
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(InvitationSchemaListener::class)]
#[CoversClass(LockedRow::class)]
#[Group('postgresql')]
final class PostgreSqlTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
