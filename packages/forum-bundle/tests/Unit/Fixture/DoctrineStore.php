<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Fixture;

use Doctrine\ORM\EntityManagerInterface;
use Phil\DoctrineBehaviours\RefuseVersionRestore;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\DoctrineBehaviours\Versions;
use Phil\DoctrineBehaviours\VersionStore;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use Psr\Clock\ClockInterface;
use ReflectionClass;
use Symfony\Component\Clock\MockClock;

/**
 * The Doctrine store as the bundle wires it, and the directories its tables are mapped from.
 */
final class DoctrineStore
{
    public static function of(EntityManagerInterface $entityManager, ClockInterface $clock = new MockClock('2026-12-02 10:00:00 UTC')): DoctrineForumRepository
    {
        return new DoctrineForumRepository($entityManager, new Versions($entityManager, $clock, new RefuseVersionRestore()), new VersionStore($entityManager));
    }

    /**
     * @return list<string>
     */
    public static function paths(): array
    {
        return [\dirname(__DIR__, 3).'/src/Domain/Model', \dirname((string) new ReflectionClass(RecordVersion::class)->getFileName())];
    }
}
