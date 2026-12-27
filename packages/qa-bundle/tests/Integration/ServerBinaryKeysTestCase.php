<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;
use Phil\QaBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the votes, the questions and the answers of `Ann`, `ann`, `ánn` and `Ann` followed by a space, and the sections `News` and
 * `news`, stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private const string QUESTION = '01JKT00000000000000000000A';

    private const string ANSWER = '01JKP00000000000000000000A';

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_qa_answer', 'phil_qa_question', 'phil_qa_vote']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $questions = new DoctrineQuestionRepository($entityManager);
        $at = $this->at('2026-12-02');

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            self::assertNull($questions->vote(self::QUESTION, $member), $member);
            self::assertNull($questions->answerBy(self::QUESTION, $member), $member);
            self::assertSame([[], []], [$questions->votesBy($member, 10), $questions->votedAmong($member, [self::QUESTION])], $member);
            self::assertSame(0, $questions->reassign($member, 'former'), $member);
        }

        self::assertSame([], $questions->list('news', QuestionSort::Newest, 10, 0));

        $questions->saveVote(new Vote(self::QUESTION, PostKind::Question, self::QUESTION, 'ann', $at));
        $questions->saveAnswer(new Answer('01JKP00000000000000000000B', self::QUESTION, 'ann', 'Another answer.', $at));

        $entityManager->clear();

        self::assertSame([3, 'ann', 'Ann'], [$questions->countVotes(self::QUESTION), $questions->vote(self::QUESTION, 'ann')?->voter(), $questions->vote(self::QUESTION, 'Ann')?->voter()]);
        self::assertSame([self::ANSWER, '01JKP00000000000000000000B'], [$questions->answerBy(self::QUESTION, 'Ann')?->id(), $questions->answerBy(self::QUESTION, 'ann')?->id()]);
        $questions->removeVotes($questions->votesBy('ann', 10));
        self::assertSame([self::QUESTION], $questions->votedAmong('Ann', [self::QUESTION]));
        self::assertSame(1, $questions->reassign('ann', 'former'));

        $question = $questions->find(self::QUESTION);
        self::assertSame(['Ann', 'Ann', 'Ann'], [$question?->author(), $question?->acceptedBy(), $question?->closedBy()]);
        self::assertSame(2, $questions->reassign('Ann', 'former'));
    }

    /**
     * The rows of `Ann` and of `bob`, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $question = new Question(self::QUESTION, 'News', 'Ann', 'A question to ask', 'Text.', $at);
        $answer = new Answer(self::ANSWER, self::QUESTION, 'Ann', 'An answer.', $at);
        $question->accept(self::ANSWER, 'Ann');
        $question->close(CloseReason::OffTopic, 'Ann', $at);

        $entityManager->persist($question);
        $entityManager->persist($answer);

        foreach (['Ann', 'bob'] as $member) {
            $entityManager->persist(new Vote(self::QUESTION, PostKind::Question, self::QUESTION, $member, $at));
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
