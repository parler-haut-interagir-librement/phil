<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Integration\Privacy;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Posts;
use Phil\QaBundle\Application\QaMaintenance;
use Phil\QaBundle\Application\Questions;
use Phil\QaBundle\Application\Votes;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;
use Phil\QaBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository;
use Phil\QaBundle\Integration\Privacy\QaPrivacy;
use Phil\QaBundle\Tests\Unit\Fixture\RecordingRecognitions;
use Phil\QaBundle\Tests\Unit\Fixture\SectionPolicy;
use Phil\Ranking\Ranker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann`, whose identifier differs by
 * its case only.
 */
abstract class QaPrivacyTestCase extends TestCase
{
    use AssertsRawErasure;

    private EntityManager $entityManager;

    private MockClock $clock;

    private Questions $questions;

    private Answers $answers;

    private Votes $votes;

    private QaPrivacy $privacy;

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

        $store = new DoctrineQuestionRepository($this->entityManager);
        $posts = new Posts($store, new SectionPolicy(), new RecordingRecognitions(), new Ranker());
        $this->clock = new MockClock('2026-12-01 10:00:00 UTC');
        $this->questions = new Questions($posts, $this->clock);
        $this->answers = new Answers($posts, $this->clock);
        $this->votes = new Votes($posts, $this->clock);
        $this->privacy = new QaPrivacy($store, $store, new QaMaintenance($posts, $this->clock));
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testTheExportGivesThePostsAndTheVotesOfTheMemberOnly(): void
    {
        [$question, $other, $answer] = $this->posts();

        self::assertSame([
            'questions' => [['id' => $question->id(), 'section' => 'course-1', 'title' => 'How do I read a stack trace?', 'body' => 'It is long.', 'asked_at' => '2026-12-01T10:00:00+00:00', 'edited_at' => '2026-12-01T10:00:03+00:00']],
            'answers' => [['id' => $answer->id(), 'question' => $other->id(), 'body' => 'From the bottom.', 'answered_at' => '2026-12-01T10:00:02+00:00', 'edited_at' => '2026-12-01T10:00:03+00:00']],
            'votes' => [['question' => $other->id(), 'post' => $other->id(), 'voted_at' => '2026-12-01T10:00:03+00:00']],
        ], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ánn')));
        $reply = $this->answers->answer($question->id(), 'Ann', 'Ask it.');
        $export = $this->privacy->export(DataSubject::fromString('Ann'));
        self::assertSame([['id' => $other->id(), 'section' => 'course-1', 'title' => 'Where does a trace begin?', 'body' => 'Body.', 'asked_at' => '2026-12-01T10:00:01+00:00', 'edited_at' => null]], $export['questions'] ?? null);
        self::assertSame([['id' => $reply->id(), 'question' => $question->id(), 'body' => 'Ask it.', 'answered_at' => '2026-12-01T10:00:03+00:00', 'edited_at' => null]], $export['answers'] ?? null);
    }

    public function testTheErasureRemovesTheVotesAndNamesNobodyAnyMore(): void
    {
        [$question, $other, $answer] = $this->posts();
        $connection = $this->entityManager->getConnection();

        $report = self::assertErasureLeavesNoPersonalValue(
            $connection,
            $this->privacy,
            DataSubject::fromString('ann'),
            PersonalColumns::named(Question::TABLE, Question::TABLE, ['author'], ['id' => $question->id()]),
            PersonalColumns::named(Answer::TABLE, Answer::TABLE, ['author'], ['id' => $answer->id()]),
            PersonalColumns::named(Vote::TABLE, Vote::TABLE, ['voter'], ['voter' => 'ann']),
        );

        self::assertSame([Question::TABLE => ErasureEffect::Pseudonymised, Answer::TABLE => ErasureEffect::Pseudonymised, Vote::TABLE => ErasureEffect::Deleted], $report->effects);
        self::assertEquals([$question->id() => 'deleted-member', $other->id() => 'Ann'], $connection->fetchAllKeyValue('SELECT id, author FROM '.Question::TABLE));
        self::assertSame(['Ann'], $connection->fetchFirstColumn('SELECT voter FROM '.Vote::TABLE));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ann')));
    }

    public function testASubjectThatIsNoMemberHasNothing(): void
    {
        $subject = DataSubject::fromString(str_repeat('a', 255));

        self::assertSame([], $this->privacy->export($subject));
        self::assertCount(3, $this->privacy->erase($subject)->effects);
    }

    /**
     * `ann` asks a question that `Ann` votes for, then answers and votes for the question of `Ann`.
     *
     * @return array{Question, Question, Answer} the question of `ann`, that of `Ann`, and the answer of `ann`
     */
    private function posts(): array
    {
        $question = $this->questions->ask('ann', 'course-1', 'How do I read a stack trace?', 'It is long.');
        $this->clock->sleep(1);
        $other = $this->questions->ask('Ann', 'course-1', 'Where does a trace begin?', 'Body.');
        $this->clock->sleep(1);
        $answer = $this->answers->answer($other->id(), 'ann', 'From the top.');
        $this->clock->sleep(1);
        $this->questions->revise($question->id(), 'ann', $question->title(), 'It is long.');
        $this->answers->revise($answer->id(), 'ann', 'From the bottom.');
        $this->votes->vote($question->id(), 'Ann');
        $this->votes->vote($other->id(), 'ann');

        return [$question, $other, $answer];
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
