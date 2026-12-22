<?php

declare(strict_types=1);

namespace Phil\ReferencesBundle\Tests\Unit\Infrastructure;

use Doctrine\Common\EventManager;
use Doctrine\Common\EventManagerInterface;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\ReferencesBundle\Infrastructure\Doctrine\FreshStoredSources;
use Phil\ReferencesBundle\Tests\Unit\Fixtures\CacheSwitchConfiguration;
use Phil\ReferencesBundle\Tests\Unit\Fixtures\Note;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FreshStoredSources::class)]
final class FreshStoredSourcesTest extends TestCase
{
    public function testTheDatabaseAnswersNotTheCopyInMemory(): void
    {
        $configuration = new CacheSwitchConfiguration();
        $listener = new class {
            /** @var list<object> */
            public array $loaded = [];

            public function postLoad(PostLoadEventArgs $event): void
            {
                $this->loaded[] = $event->getObject();
            }
        };
        $eventManager = new EventManager();
        $eventManager->addEventListener([Events::postLoad], $listener);

        $entityManager = $this->entityManager($configuration, $eventManager);

        $note = new Note('1', 'in memory');
        $entityManager->persist($note);
        $entityManager->flush();
        $entityManager->getConnection()->executeStatement("UPDATE note SET text = 'stored'");

        $stored = new FreshStoredSources()->read($entityManager, $note);

        self::assertInstanceOf(Note::class, $stored);
        self::assertSame(['stored', 'in memory'], [$stored->text, $note->text]);
        self::assertSame([$stored], $listener->loaded, 'the listeners of the application hear of it');

        [[$switched, $enabled]] = $configuration->switches->getArrayCopy();
        self::assertFalse($enabled, 'the second-level cache is not asked');
        self::assertNotSame($configuration, $switched, 'the application keeps its own cache');

        $entityManager->getConnection()->executeStatement('DELETE FROM note');
        self::assertNull(new FreshStoredSources()->read($entityManager, $note));
    }

    public function testAnotherKindOfEventManagerIsDoneWithout(): void
    {
        $configuration = new CacheSwitchConfiguration();
        $entityManager = $this->entityManager($configuration, new EventManager());
        $note = new Note('1', 'stored');
        $entityManager->persist($note);
        $entityManager->flush();

        $decorated = self::createStub(EntityManagerInterface::class);
        $decorated->method('getConfiguration')->willReturn($configuration);
        $decorated->method('getConnection')->willReturn($entityManager->getConnection());
        $decorated->method('getClassMetadata')->willReturn($entityManager->getClassMetadata(Note::class));
        $decorated->method('getEventManager')->willReturn(self::createStub(EventManagerInterface::class));

        self::assertEquals($note, new FreshStoredSources()->read($decorated, $note));
    }

    private function entityManager(CacheSwitchConfiguration $configuration, EventManager $eventManager): EntityManager
    {
        $configuration->setMetadataDriverImpl(new AttributeDriver([]));
        $configuration->enableNativeLazyObjects(true);

        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration, $eventManager);
        new SchemaTool($entityManager)->createSchema([$entityManager->getClassMetadata(Note::class)]);

        return $entityManager;
    }
}
