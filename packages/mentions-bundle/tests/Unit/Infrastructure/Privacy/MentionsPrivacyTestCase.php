<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\MentionsBundle\Domain\Model\RecordedMention;
use Phil\MentionsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MentionsBundle\Infrastructure\Doctrine\DoctrineMentionRepository;
use Phil\MentionsBundle\Infrastructure\Privacy\MentionsPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann` and `ann` followed by a
 * space, whose references a collation could take for the same.
 */
abstract class MentionsPrivacyTestCase extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineMentionRepository $store;

    private MentionsPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($this->connect(), $configuration);
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        $tool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->store = new DoctrineMentionRepository($this->entityManager);
        $this->privacy = new MentionsPrivacy($this->store);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    /**
     * @return iterable<string, array{string, string}> the subject, then the kind the module is configured with
     */
    public static function subjects(): iterable
    {
        yield 'an identifier' => ['ann', 'user'];
        yield 'a reference' => ['user:ann', 'account'];
    }

    #[DataProvider('subjects')]
    public function testTheExportGivesTheMentionsOfTheMemberAndThoseTheyWrote(string $subject, string $kind): void
    {
        $this->mentions();

        self::assertSame([
            'received' => [
                ['subject' => 'comment:1', 'at' => '2026-12-01T10:00:00+00:00'],
                ['subject' => 'comment:2', 'at' => '2026-12-01T10:00:01+00:00'],
            ],
            'written' => [['subject' => 'comment:3', 'member' => 'user:Ann', 'at' => '2026-12-01T10:00:02+00:00']],
        ], new MentionsPrivacy($this->store, $kind)->export(DataSubject::fromString($subject)));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ánn')));
    }

    #[DataProvider('subjects')]
    public function testTheErasureLeavesNoMentionOfTheMemberNorTheirName(string $subject, string $kind): void
    {
        $this->mentions();
        $connection = $this->entityManager->getConnection();
        $privacy = new MentionsPrivacy($this->store, $kind);

        $report = $privacy->erase(DataSubject::fromString($subject));

        self::assertSame([RecordedMention::TABLE.'.member' => ErasureEffect::Deleted, RecordedMention::TABLE.'.author' => ErasureEffect::Pseudonymised], $report->effects);
        self::assertSame([
            ['id' => 'c', 'subject' => 'comment:3', 'member' => 'user:Ann', 'author' => 'member:deleted-member'],
            ['id' => 'e', 'subject' => 'comment:1', 'member' => 'user:Ann', 'author' => 'user:bob'],
            ['id' => 'f', 'subject' => 'comment:4', 'member' => 'user:ann ', 'author' => 'user:ann '],
            ['id' => 'g', 'subject' => 'user:Ann', 'member' => 'user:cid', 'author' => 'user:Ann'],
        ], $connection->fetchAllAssociative('SELECT id, subject, member, author FROM '.RecordedMention::TABLE.' ORDER BY id'));
        self::assertSame([], $privacy->export(DataSubject::fromString($subject)));
        self::assertEquals($report, $privacy->erase(DataSubject::fromString($subject)));
    }

    /**
     * `ann` is mentioned in two comments, mentions `Ann` in a third, and has a page of their own that mentions `bob`.
     */
    private function mentions(): void
    {
        $mentions = [];

        foreach ([
            ['a', 'comment:1', 'user:ann', 'user:bob'],
            ['b', 'comment:2', 'user:ann', 'user:Ann'],
            ['c', 'comment:3', 'user:Ann', 'user:ann'],
            ['d', 'user:ann', 'user:bob', 'user:cid'],
            ['e', 'comment:1', 'user:Ann', 'user:bob'],
            ['f', 'comment:4', 'user:ann ', 'user:ann '],
            ['g', 'user:Ann', 'user:cid', 'user:Ann'],
        ] as $second => [$id, $subject, $member, $author]) {
            $mentions[] = RecordedMention::record($id, ResourceReference::fromString($subject), ResourceReference::fromString($member), ResourceReference::fromString($author), new DateTimeImmutable(\sprintf('2026-12-01 10:00:%02d UTC', $second)));
        }

        $this->store->change($mentions, []);
    }

    /**
     * The variable of the server's URL, or null for SQLite in memory.
     */
    abstract protected function variable(): ?string;

    private function connect(): Connection
    {
        $variable = $this->variable();

        if (null === $variable) {
            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        }

        $url = getenv($variable);

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $variable));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
