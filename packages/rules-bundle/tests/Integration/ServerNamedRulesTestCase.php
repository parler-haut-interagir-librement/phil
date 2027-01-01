<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Domain\Exception\StaleRule;
use Phil\RulesBundle\Domain\Model\NamedRule;
use Phil\RulesBundle\Infrastructure\Doctrine\DoctrineNamedRuleRepository;
use Phil\RulesBundle\Tests\Fixtures\Rules;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The named rules on a real server read from the environment: the first revision, which Doctrine leaves to the default
 * of the column, is the one the rule was defined at.
 */
abstract class ServerNamedRulesTestCase extends TestCase
{
    private EntityManager $entityManager;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url)), $configuration);
        $tool = new SchemaTool($this->entityManager);
        $metadata = [$this->entityManager->getClassMetadata(NamedRule::class)];
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testARuleDefinedAgainIsNotTheOneAnOlderFormRead(): void
    {
        $store = new DoctrineNamedRuleRepository($this->entityManager);
        $book = new RuleBook($store, Rules::scopes(), new MockClock('2026-11-28 10:00:00'));
        $first = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();
        $second = $book->define('intro', 'course.access', Rules::STUDENTS, expectedRevision: $first)->revision();
        $this->entityManager->clear();

        self::assertSame($first + 1, $second);
        self::assertSame($second, $store->get('intro')?->revision());

        $book->remove('intro', $second);
        $again = $book->define('intro', 'course.access', Rules::STUDENTS)->revision();
        $this->entityManager->clear();

        self::assertSame($again, $store->get('intro')->revision());

        $this->expectException(StaleRule::class);

        $book->define('intro', 'course.access', Rules::PREREQUISITES, expectedRevision: $second);
    }
}
