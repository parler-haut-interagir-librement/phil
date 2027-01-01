<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Exception\LastOrganizer;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Two requests on two connections of a real server, read from the environment: the second change of a group waits for
 * the first, then reads what it wrote. SQLite, which has one writer, proves nothing of it.
 */
abstract class ServerLocksTestCase extends TestCase
{
    use AssertsThrown;

    /** @var list<EntityManager> */
    private array $entityManagers = [];

    /** The variable of the server's URL. */
    abstract protected function variable(): string;

    /** The statement that makes a connection wait one second for a lock. */
    abstract protected function waitOneSecond(): string;

    /** What the server says of a lock it did not give in time. */
    abstract protected function timeout(): string;

    public function testTwoOrganizersWhoLeaveAtOnceLeaveOne(): void
    {
        $first = $this->request();
        $tool = new SchemaTool($first);
        $metadata = $first->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $groups = $this->groupsOver($first);
        $id = $groups->create('bo', 'chess', 'Chess')->id();
        $groups->join($id, 'ana');
        $groups->changeRole($id, 'bo', 'ana', GroupRole::Organizer);

        $second = $this->request();
        $store = new DoctrineGroupRepository($first);
        $store->transactional(function () use ($store, $groups, $id, $second): void {
            $store->lock($id);
            self::assertThrown(DriverException::class, $this->timeout(), fn () => $this->groupsOver($second)->leave($id, 'ana'));
            $groups->leave($id, 'bo');
        });

        self::assertThrown(LastOrganizer::class, $id, fn () => $this->groupsOver($this->request())->leave($id, 'ana'));
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->entityManagers as $entityManager) {
            $entityManager->getConnection()->close();
        }

        $this->entityManagers = [];
    }

    private function request(): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $connection->executeStatement($this->waitOneSecond());

        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        return $this->entityManagers[] = new EntityManager($connection, $configuration);
    }

    private function groupsOver(EntityManager $entityManager): Groups
    {
        return new Groups(new DoctrineGroupRepository($entityManager), new DoctrineMeetingRepository($entityManager), new Spaces(new ModuleRegistry([]), new InMemorySpaceStore()), new OpenCreationPolicy(), new MockClock('2026-12-02 10:00:00'));
    }
}
