<?php

declare(strict_types=1);

namespace Phil\PollBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\Poll\Ballot;
use Phil\Poll\PollRules;
use Phil\PollBundle\Domain\Model\Participation;
use Phil\PollBundle\Domain\Model\Poll;
use Phil\PollBundle\Domain\Model\Vote;
use Phil\PollBundle\Domain\Status\ResultsVisibility;
use Phil\PollBundle\Domain\ValueObject\PollOption;
use Phil\PollBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\PollBundle\Infrastructure\Doctrine\DoctrinePollRepository;
use Phil\PollBundle\Infrastructure\Doctrine\DoctrineVoteRepository;
use Phil\PollBundle\Infrastructure\Privacy\PollPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann` and `ann` followed by a
 * space, whose references a collation could take for the same.
 */
abstract class PollPrivacyTestCase extends TestCase
{
    private EntityManager $entityManager;

    private DoctrinePollRepository $polls;

    private DoctrineVoteRepository $votes;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($this->connect(), $configuration);
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        $tool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();

        if (null === $this->variable()) {
            // SQLite tells `Ann` from `ann`: the column folds the case here as it does in a default MySQL.
            $this->entityManager->getClassMetadata(Poll::class)->fieldMappings['createdBy']->options = ['collation' => 'NOCASE'];
        }

        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->polls = new DoctrinePollRepository($this->entityManager);
        $this->votes = new DoctrineVoteRepository($this->entityManager);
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
    public function testTheExportGivesTheBallotsTheParticipationsAndThePolls(string $subject, string $kind): void
    {
        $this->ballots();
        $privacy = $this->privacy($kind);

        self::assertSame([
            'ballots' => [['poll' => 'p1', 'question' => 'Which day?', 'choices' => ['a'], 'cast_at' => '2026-12-01T10:00:00+00:00']],
            'participations' => [['poll' => 'p2', 'question' => 'Which chair?']],
            'created' => [['poll' => 'p2', 'question' => 'Which chair?', 'created_at' => '2026-12-01T09:00:00+00:00']],
        ], $privacy->export(DataSubject::fromString($subject)));
        self::assertSame([], $privacy->export(DataSubject::fromString('ánn')));
        self::assertSame(['p2'], array_map(static fn (Poll $poll): string => $poll->id, $this->polls->createdBy(ResourceReference::of('user', 'ann'))));
    }

    #[DataProvider('subjects')]
    public function testTheErasureLeavesTheCountsAndNamesNobodyAnyMore(string $subject, string $kind): void
    {
        $this->ballots();
        $this->entityManager->clear();
        $connection = $this->entityManager->getConnection();
        $privacy = $this->privacy($kind);

        $report = $privacy->erase(DataSubject::fromString($subject));

        self::assertSame([Vote::TABLE => ErasureEffect::Anonymised, Participation::TABLE => ErasureEffect::Deleted, Poll::TABLE => ErasureEffect::Pseudonymised], $report->effects);
        self::assertSame([2, 2], [$this->votes->count('p1'), $this->votes->count('p2')]);
        self::assertSame(['v1' => null, 'v2' => 'user:Ann', 'v3' => 'user:ann ', 'v4' => null, 'v5' => null], $connection->fetchAllKeyValue('SELECT id, voter FROM '.Vote::TABLE.' ORDER BY id'));
        self::assertSame(['v2', 'v3'], $connection->fetchFirstColumn('SELECT id FROM '.Vote::TABLE.' WHERE cast_at IS NOT NULL ORDER BY id'));
        self::assertSame(['user:Ann'], $connection->fetchFirstColumn('SELECT voter FROM '.Participation::TABLE));
        self::assertSame(['p1' => 'user:Ann', 'p2' => 'member:deleted-member'], $connection->fetchAllKeyValue('SELECT id, created_by FROM '.Poll::TABLE.' ORDER BY id'));
        self::assertSame([], $privacy->export(DataSubject::fromString($subject)));
        self::assertEquals($report, $privacy->erase(DataSubject::fromString($subject)));
    }

    public function testABallotOutlivesItsPoll(): void
    {
        $ann = ResourceReference::of('user', 'ann');
        $this->votes->add(Vote::named('v1', 'gone', $ann, Ballot::of(['a']), new DateTimeImmutable('2026-12-01 10:00:00 UTC')));
        $this->votes->add(Vote::anonymous('v2', 'left', str_repeat('a', 64), Ballot::of(['a'])), Participation::of('left', $ann));

        self::assertSame([
            'ballots' => [['poll' => 'gone', 'question' => null, 'choices' => ['a'], 'cast_at' => '2026-12-01T10:00:00+00:00']],
            'participations' => [['poll' => 'left', 'question' => null]],
        ], $this->privacy('user')->export(DataSubject::fromString('ann')));
    }

    private function privacy(string $kind): PollPrivacy
    {
        return new PollPrivacy($this->polls, $this->polls, $this->votes, $kind);
    }

    /**
     * A named poll of `Ann` and an anonymous one of `ann`, where both cast a ballot, and a third where `ann `
     * did.
     */
    private function ballots(): void
    {
        $now = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        [$ann, $other, $spaced] = array_map(static fn (string $id): ResourceReference => ResourceReference::of('user', $id), ['ann', 'Ann', 'ann ']);

        foreach ([['p1', 'Which day?', false, $other], ['p2', 'Which chair?', true, $ann]] as [$id, $question, $anonymous, $creator]) {
            $this->polls->save(Poll::create($id, $question, [PollOption::of('a', 'A'), PollOption::of('b', 'B')], PollRules::single(['a', 'b']), 'choices', $anonymous, ResultsVisibility::AfterVoting, $creator, new DateTimeImmutable('2026-12-01 09:00:00 UTC')));
        }

        $this->votes->add(Vote::named('v1', 'p1', $ann, Ballot::of(['a']), $now));
        $this->votes->add(Vote::named('v2', 'p1', $other, Ballot::of(['b']), $now));
        $this->votes->add(Vote::named('v3', 'p3', $spaced, Ballot::of(['b']), $now));
        $this->votes->add(Vote::anonymous('v4', 'p2', str_repeat('a', 64), Ballot::of(['a'])), Participation::of('p2', $ann));
        $this->votes->add(Vote::anonymous('v5', 'p2', str_repeat('b', 64), Ballot::of(['b'])), Participation::of('p2', $other));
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
