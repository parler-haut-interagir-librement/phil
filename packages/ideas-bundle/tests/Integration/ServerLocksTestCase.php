<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Infrastructure\Doctrine\DoctrineIdeaRepository;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\TestCase;

/**
 * Two requests on two connections of a real server, read from the environment: the second change of an idea waits for
 * the first, then is given what it wrote. SQLite, which has one writer, proves nothing of it.
 */
abstract class ServerLocksTestCase extends TestCase
{
    use AssertsThrown;

    private const string IDEA = '01JKT00000000000000000000A';

    /** @var list<EntityManager> */
    private array $entityManagers = [];

    /** The variable of the server's URL. */
    abstract protected function variable(): string;

    /** The statement that makes a connection wait one second for a lock. */
    abstract protected function waitOneSecond(): string;

    /** What the server says of a lock it did not give in time. */
    abstract protected function timeout(): string;

    public function testTheSecondChangeWaitsThenReadsTheFirst(): void
    {
        $first = $this->request();
        $tool = new SchemaTool($first);
        $metadata = $first->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $ideas = new DoctrineIdeaRepository($first);
        $ideas->save(new Idea(self::IDEA, 'product', 'ana', 'A dark theme for the editor', 'Easier at night.', new DateTimeImmutable('2026-12-01 10:00 UTC')));

        $late = new DoctrineIdeaRepository($this->request());
        $read = new DoctrineIdeaRepository($this->request());
        self::assertSame(0, $read->find(self::IDEA)?->supports());

        $ideas->change(self::IDEA, function (Idea $idea) use ($late): void {
            $idea->countSupports(1);
            self::assertThrown(DriverException::class, $this->timeout(), static fn (): ?Idea => $late->change(self::IDEA, static function (): void {
                self::fail('The idea is held by the first request.');
            }));
        });

        $changed = $read->change(self::IDEA, static function (Idea $idea): void {
            $idea->countSupports($idea->supports() + 1);
        });
        self::assertSame(2, $changed?->supports());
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
}
