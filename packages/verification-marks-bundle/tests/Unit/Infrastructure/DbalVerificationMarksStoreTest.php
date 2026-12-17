<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\Exception\MarkLimitReached;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Application\Exception\StandingMarkExists;
use Phil\VerificationMarksBundle\Application\Exception\StoredMarkUnreadable;
use Phil\VerificationMarksBundle\Application\Exception\VerificationMarksBundleExceptionInterface;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\DbalVerificationMarksStore;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables;
use Phil\VerificationMarksBundle\Tests\Unit\Fixture\SlotThief;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DbalVerificationMarksStore::class)]
#[CoversClass(StoredMarkUnreadable::class)]
#[CoversClass(StandingMarkExists::class)]
final class DbalVerificationMarksStoreTest extends TestCase
{
    private const string TOKEN = '0123456789abcdef0123456789abcdef';

    private Connection $connection;

    private DbalVerificationMarksStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (VerificationMarksTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->store = new DbalVerificationMarksStore($this->connection);
    }

    public function testAMarkComesBackWholeInUtcToTheSecond(): void
    {
        $toronto = new DateTimeZone('America/Toronto');
        $mark = new Mark(
            $this->id(1),
            $this->subject('é/1'),
            Kind::Granted,
            'Author of the book',
            'verifier-1',
            new DateTimeImmutable('2026-06-01 08:30:15.75', $toronto),
            new DateTimeImmutable('2026-06-02 08:30:15', $toronto),
            null,
            new DateTimeImmutable('2026-06-03 00:00:00.5 UTC'),
            'verifier-2',
            'Not the author after all.',
        );
        $this->store->save($mark);

        $found = $this->store->find($this->id(1));

        self::assertNotNull($found);
        self::assertSame([
            'id' => $this->id(1),
            'subject' => 'member:é/1',
            'kind' => 'granted',
            'claim' => 'Author of the book',
            'issuer' => 'verifier-1',
            'issued_at' => '2026-06-01T12:30:15+00:00',
            'checked_at' => '2026-06-02T12:30:15+00:00',
            'proof' => null,
            'revoked_at' => '2026-06-03T00:00:00+00:00',
            'revoked_by' => 'verifier-2',
            'revocation_reason' => 'Not the author after all.',
        ], $found->toArray());
        self::assertSame('UTC', $found->issuedAt->getTimezone()->getName());
        self::assertNull($this->store->find($this->id(2)));
    }

    public function testASaveOfTheSameMarkUpdatesIt(): void
    {
        $mark = $this->mark(1, 'ada', Kind::Link, 'https://site.example.net/');
        $this->store->save($mark);
        $this->store->save($mark->checked(new DateTimeImmutable('2026-07-01 00:00:00 UTC'), 'https://example.com/@ada'));
        $this->store->save($mark->revoked(new DateTimeImmutable('2026-07-02 00:00:00 UTC'), null, 'Lost.'));

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.VerificationMarksTables::MARKS));
        self::assertFalse($this->store->find($this->id(1))?->isStanding() ?? true);
        self::assertNull($this->connection->fetchOne('SELECT standing_key FROM '.VerificationMarksTables::MARKS));
    }

    public function testTheStandingMarkIsFoundByItsClaim(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Link, 'https://site.example.net/'));
        $this->store->save($this->mark(2, 'ada', Kind::Domain, 'example.org'));

        self::assertSame($this->id(1), $this->store->findStanding($this->subject('ada'), Kind::Link, 'https://site.example.net/')?->id);
        self::assertNull($this->store->findStanding($this->subject('ada'), Kind::Domain, 'https://site.example.net/'));
        self::assertNull($this->store->findStanding($this->subject('bob'), Kind::Link, 'https://site.example.net/'));
        self::assertNull($this->store->findStanding(new SubjectRef('author', 'ada'), Kind::Link, 'https://site.example.net/'));
        self::assertNull($this->store->findStanding($this->subject('ada'), Kind::Link, 'https://site.example.net'));
    }

    public function testTheKeyKeepsTheSubjectTheKindAndTheClaimApart(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Granted, 'example.org'));
        $this->store->save($this->mark(2, 'ada', Kind::Domain, 'example.org'));
        $this->store->save(new Mark($this->id(3), new SubjectRef('author', 'ada'), Kind::Domain, 'example.org', null, new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-01 10:00:00 UTC')));

        self::assertSame($this->id(1), $this->store->findStanding($this->subject('ada'), Kind::Granted, 'example.org')?->id);
        self::assertSame($this->id(2), $this->store->findStanding($this->subject('ada'), Kind::Domain, 'example.org')?->id);
        self::assertSame($this->id(3), $this->store->findStanding(new SubjectRef('author', 'ada'), Kind::Domain, 'example.org')?->id);
        $key = $this->connection->fetchOne('SELECT standing_key FROM '.VerificationMarksTables::MARKS.' WHERE id = ?', [$this->id(1)]);
        self::assertIsString($key);
        self::assertSame(64, \strlen($key));
    }

    public function testASecondStandingMarkOfTheSameClaimIsRefused(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Automated, ''));

        try {
            $this->store->save($this->mark(2, 'ada', Kind::Automated, ''));
            self::fail('A second standing mark was saved.');
        } catch (StandingMarkExists $standingMarkExists) {
            self::assertInstanceOf(VerificationMarksBundleExceptionInterface::class, $standingMarkExists);
            self::assertSame('The subject "member:ada" already holds that standing mark of the kind "automated".', $standingMarkExists->getMessage());
        }

        self::assertNull($this->store->find($this->id(2)));
    }

    public function testARefusalInsideTheApplicationsTransactionLeavesItOpen(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Automated, ''));

        $this->connection->transactional(function (): void {
            try {
                $this->store->save($this->mark(2, 'ada', Kind::Automated, ''));
            } catch (StandingMarkExists) {
            }

            $this->store->save($this->mark(3, 'bob', Kind::Automated, ''));
        });

        self::assertNotNull($this->store->find($this->id(3)));
    }

    public function testARevokedMarkLetsAStandingOneOfTheSameClaimIn(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Automated, '')->revoked(new DateTimeImmutable('2026-06-02 00:00:00 UTC'), null, 'No.'));
        $this->store->save($this->mark(2, 'ada', Kind::Automated, ''));
        $this->store->save($this->mark(3, 'ada', Kind::Automated, '')->revoked(new DateTimeImmutable('2026-06-02 00:00:00 UTC'), null, 'No.'));

        self::assertSame($this->id(2), $this->store->findStanding($this->subject('ada'), Kind::Automated, '')?->id);
        self::assertSame(1, $this->store->countStanding($this->subject('ada')));
        self::assertSame(0, $this->store->countStanding($this->subject('bob')));
    }

    public function testAStandingMarkTakesTheLowestFreePlaceAndARevokedOneGivesItBack(): void
    {
        foreach ([1, 2, 3] as $n) {
            $this->store->save($this->mark($n, 'ada', Kind::Granted, 'Statement '.$n));
        }

        $this->store->save($this->mark(9, 'bob', Kind::Granted, 'Statement 9'));
        $this->store->save(($this->store->find($this->id(2)) ?? self::fail())->revoked(new DateTimeImmutable('2026-06-02 00:00:00 UTC'), null, 'No.'));
        $this->store->save(($this->store->find($this->id(3)) ?? self::fail())->checked(new DateTimeImmutable('2026-06-03 00:00:00 UTC'), null));
        $this->store->save($this->mark(4, 'ada', Kind::Granted, 'Statement 4'));
        $this->store->save($this->mark(5, 'ada', Kind::Granted, 'Statement 5')->revoked(new DateTimeImmutable('2026-06-02 00:00:00 UTC'), null, 'No.'));

        self::assertSame([1 => 0, 2 => null, 3 => 2, 4 => 1, 5 => null, 9 => 0], $this->slots());
    }

    public function testTheTableKeepsASubjectToFiftyStandingMarks(): void
    {
        for ($n = 1; $n <= 50; ++$n) {
            $this->store->save($this->mark($n, 'ada', Kind::Granted, 'Statement '.$n));
        }

        try {
            $this->store->save($this->mark(51, 'ada', Kind::Granted, 'Statement 51'));
            self::fail('A fifty-first standing mark was saved.');
        } catch (MarkLimitReached $markLimitReached) {
            self::assertSame('The subject "member:ada" holds 50 standing marks already, the most it may.', $markLimitReached->getMessage());
        }

        $this->store->save($this->mark(52, 'ada', Kind::Granted, 'Statement 52')->revoked(new DateTimeImmutable('2026-06-02 00:00:00 UTC'), null, 'No.'));
        $this->store->save($this->mark(53, 'bob', Kind::Granted, 'Statement 53'));

        self::assertNull($this->store->find($this->id(51)));
        self::assertSame(range(0, 49), \array_slice($this->slots(), 0, 50));
        self::assertSame(50, $this->store->countStanding($this->subject('ada')));
    }

    public function testTheTableRefusesASecondStandingMarkInAPlace(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Granted, 'Statement 1'));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->connection->insert(VerificationMarksTables::MARKS, [
            'id' => $this->id(2), 'subject_type' => 'member', 'subject_id' => 'ada', 'kind' => 'granted', 'claim' => 'Statement 2',
            'standing_key' => str_repeat('a', 64), 'standing_slot' => 0, 'issued_at' => '2026-06-01 10:00:00', 'checked_at' => '2026-06-01 10:00:00',
        ]);
    }

    public function testAPlaceTakenMeanwhileIsPassedForTheNextFreeOne(): void
    {
        $thief = new SlotThief();
        [$connection, $store] = $this->raced($thief);
        $store->save($this->mark(1, 'ada', Kind::Granted, 'Statement 1'));
        $store->save($this->mark(2, 'ada', Kind::Granted, 'Statement 2')->revoked(new DateTimeImmutable('2026-06-02 00:00:00 UTC'), null, 'No.'));

        $thief->arm('ada', 1);
        $thief->arm('ada', 2);

        $store->save($this->mark(3, 'ada', Kind::Granted, 'Statement 3'));

        self::assertEquals(3, $connection->fetchOne('SELECT standing_slot FROM '.VerificationMarksTables::MARKS.' WHERE id = ?', [$this->id(3)]));
        self::assertSame(4, $store->countStanding($this->subject('ada')));
    }

    public function testAPlaceTakenUnseenIsPassedForTheOneAfterItWithoutTryingItAgain(): void
    {
        $thief = new SlotThief(stale: true);
        [$connection, $store] = $this->raced($thief);
        $store->save($this->mark(1, 'ada', Kind::Granted, 'Statement 1'));
        $store->save($this->mark(2, 'ada', Kind::Granted, 'Statement 2'));

        $thief->arm('ada', 2);
        $thief->transactions = 0;

        $store->save($this->mark(3, 'ada', Kind::Granted, 'Statement 3'));

        self::assertEquals(3, $connection->fetchOne('SELECT standing_slot FROM '.VerificationMarksTables::MARKS.' WHERE id = ?', [$this->id(3)]));
        self::assertSame(2, $thief->transactions);
    }

    public function testTheLastPlaceTakenMeanwhileRefusesTheMark(): void
    {
        $thief = new SlotThief();
        [, $store] = $this->raced($thief);

        for ($n = 1; $n <= 49; ++$n) {
            $store->save($this->mark($n, 'ada', Kind::Granted, 'Statement '.$n));
        }

        $thief->arm('ada', 49);

        try {
            $store->save($this->mark(50, 'ada', Kind::Granted, 'Statement 50'));
            self::fail('A fifty-first standing mark was saved.');
        } catch (MarkLimitReached) {
        }

        self::assertNull($store->find($this->id(50)));
        self::assertSame(50, $store->countStanding($this->subject('ada')));
    }

    public function testTheSameMarkSavedMeanwhileIsToldApartFromATakenPlace(): void
    {
        $thief = new SlotThief();
        [, $store] = $this->raced($thief);
        $store->save($this->mark(1, 'ada', Kind::Automated, ''));
        $thief->arm('ada', 1);

        $this->expectException(StandingMarkExists::class);

        $store->save($this->mark(2, 'ada', Kind::Automated, ''));
    }

    public function testTheExpiredChallengesArePurged(): void
    {
        $this->store->saveChallenge($this->challenge($this->subject('ada'), 'example.org', self::TOKEN));
        $this->store->saveChallenge(new DomainChallenge($this->subject('ada'), new DomainProof('verification-mark', 'example.com', self::TOKEN), new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-08 10:00:01 UTC')));
        $this->store->saveChallenge($this->challenge($this->subject('bob'), 'example.org', self::TOKEN));

        self::assertSame(0, $this->store->purgeExpiredChallenges(new DateTimeImmutable('2026-06-08 09:59:59 UTC')));
        self::assertSame(2, $this->store->purgeExpiredChallenges(new DateTimeImmutable('2026-06-08 06:00:00 America/Toronto')));
        self::assertNull($this->store->findChallenge($this->subject('ada'), 'example.org'));
        self::assertNull($this->store->findChallenge($this->subject('bob'), 'example.org'));
        self::assertNotNull($this->store->findChallenge($this->subject('ada'), 'example.com'));
    }

    public function testTheMarksOfASubjectInTheOrderTheyWereIssued(): void
    {
        $this->store->save($this->mark(3, 'ada', Kind::Domain, 'example.org', '2026-06-01 10:00:00'));
        $this->store->save($this->mark(1, 'ada', Kind::Automated, '', '2026-06-02 10:00:00'));
        $this->store->save($this->mark(2, 'ada', Kind::Granted, 'Author', '2026-06-01 10:00:00'));
        $this->store->save($this->mark(4, 'bob', Kind::Automated, ''));

        self::assertSame([$this->id(2), $this->id(3), $this->id(1)], $this->ids($this->store->marksOf($this->subject('ada'))));
        self::assertSame([], $this->store->marksOf($this->subject('cy')));
    }

    public function testTheSubjectsWithAStandingMarkOfAKind(): void
    {
        $this->store->save($this->mark(1, 'cy', Kind::Automated, '', '2026-06-03 10:00:00'));
        $this->store->save($this->mark(2, 'ada', Kind::Automated, '', '2026-06-01 10:00:00'));
        $this->store->save($this->mark(3, 'bob', Kind::Automated, '', '2026-06-02 10:00:00')->revoked(new DateTimeImmutable('2026-06-04 00:00:00 UTC'), null, 'No.'));
        $this->store->save($this->mark(4, 'dee', Kind::Link, 'https://site.example.net/', '2026-05-01 10:00:00'));
        $this->store->save($this->mark(5, 'ada', Kind::Link, 'https://site.example.net/', '2026-05-01 10:00:00'));
        $this->store->save($this->mark(6, 'eve', Kind::Automated, '', '2026-06-05 10:00:00'));

        self::assertSame(['member:ada', 'member:cy', 'member:eve'], $this->keys($this->store->subjectsWith(Kind::Automated, 10, 0)));
        self::assertSame(['member:cy'], $this->keys($this->store->subjectsWith(Kind::Automated, 1, 1)));
        self::assertSame(['member:dee', 'member:ada'], $this->keys($this->store->subjectsWith(Kind::Link, 10, 0)));
        self::assertSame([], $this->store->subjectsWith(Kind::Membership, 10, 0));
    }

    public function testTheProvenMarksDueTheOldestCheckFirst(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Link, 'https://site.example.net/', '2026-06-03 10:00:00'));
        $this->store->save($this->mark(2, 'ada', Kind::Domain, 'example.org', '2026-06-01 10:00:00'));
        $this->store->save($this->mark(3, 'bob', Kind::Granted, 'Author', '2026-05-01 10:00:00'));
        $this->store->save($this->mark(4, 'bob', Kind::Link, 'https://site.example.net/', '2026-05-01 10:00:00')->revoked(new DateTimeImmutable('2026-06-04 00:00:00 UTC'), null, 'Lost.'));
        $this->store->save($this->mark(5, 'cy', Kind::Link, 'https://site.example.net/', '2026-06-05 10:00:00'));

        self::assertSame([$this->id(2), $this->id(1)], $this->ids($this->store->provenCheckedBefore(new DateTimeImmutable('2026-06-05 10:00:00 UTC'), 10)));
        self::assertSame([$this->id(2)], $this->ids($this->store->provenCheckedBefore(new DateTimeImmutable('2026-06-05 10:00:00 UTC'), 1)));
        self::assertSame([], $this->store->provenCheckedBefore(new DateTimeImmutable('2026-06-01 10:00:00 UTC'), 10));
    }

    public function testAChallengeComesBackAndIsReplaced(): void
    {
        $subject = $this->subject('ada');
        $this->store->saveChallenge($this->challenge($subject, 'example.org', self::TOKEN));
        $this->store->saveChallenge($this->challenge($subject, 'example.org', 'fedcba9876543210fedcba9876543210'));
        $this->store->saveChallenge($this->challenge($subject, 'example.com', self::TOKEN));

        $found = $this->store->findChallenge($subject, 'example.org');

        self::assertNotNull($found);
        self::assertSame('fedcba9876543210fedcba9876543210', $found->proof->token);
        self::assertSame('verification-mark', $found->proof->name);
        self::assertSame('2026-06-01 10:00:00 UTC', $found->startedAt->format('Y-m-d H:i:s T'));
        self::assertSame('2026-06-08 10:00:00 UTC', $found->expiresAt->format('Y-m-d H:i:s T'));
        self::assertTrue($found->subject->equals($subject));
        self::assertNull($this->store->findChallenge($this->subject('bob'), 'example.org'));
        self::assertEquals(2, $this->connection->fetchOne('SELECT COUNT(*) FROM '.VerificationMarksTables::CHALLENGES));

        $author = new SubjectRef('author', 'ada');
        $this->store->saveChallenge($this->challenge($author, 'example.org', self::TOKEN));
        $this->store->deleteChallenge($subject, 'example.org');

        self::assertNull($this->store->findChallenge($subject, 'example.org'));
        self::assertNotNull($this->store->findChallenge($subject, 'example.com'));
        self::assertNotNull($this->store->findChallenge($author, 'example.org'));
    }

    public function testTheMarksAMemberIssuedOrRevoked(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Granted, 'Author', '2026-06-03 10:00:00', 'verifier-1'));
        $this->store->save($this->mark(2, 'bob', Kind::Granted, 'Author', issuer: 'verifier-2')->revoked(new DateTimeImmutable('2026-06-02 00:00:00 UTC'), 'verifier-1', 'No.'));
        $this->store->save($this->mark(3, 'cy', Kind::Granted, 'Author', issuer: 'verifier-2'));

        self::assertSame([$this->id(2), $this->id(1)], $this->ids($this->store->marksInvolving('verifier-1')), 'In the order they were issued.');

        $this->store->forgetMember('verifier-1');

        self::assertSame([], $this->store->marksInvolving('verifier-1'));
        self::assertNull($this->store->find($this->id(1))?->issuer);
        self::assertNull($this->store->find($this->id(2))?->revokedBy);
        self::assertSame('verifier-2', $this->store->find($this->id(2))?->issuer);
        self::assertSame('verifier-2', $this->store->find($this->id(3))?->issuer);
    }

    public function testForgettingASubjectRemovesItsMarksAndChallenges(): void
    {
        $ada = $this->subject('ada');
        $this->store->save($this->mark(1, 'ada', Kind::Automated, ''));
        $this->store->save($this->mark(2, 'bob', Kind::Automated, ''));
        $this->store->saveChallenge($this->challenge($ada, 'example.org', self::TOKEN));
        $this->store->saveChallenge($this->challenge($this->subject('bob'), 'example.org', self::TOKEN));

        $author = new SubjectRef('author', 'ada');
        $this->store->save(new Mark($this->id(3), $author, Kind::Automated, '', null, new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-01 10:00:00 UTC')));
        $this->store->saveChallenge($this->challenge($author, 'example.org', self::TOKEN));

        $this->store->forgetSubject($ada);

        self::assertSame([], $this->store->marksOf($ada));
        self::assertNull($this->store->findChallenge($ada, 'example.org'));
        self::assertNotNull($this->store->find($this->id(2)));
        self::assertNotNull($this->store->findChallenge($this->subject('bob'), 'example.org'));
        self::assertNotNull($this->store->find($this->id(3)), 'A subject of another type keeps its marks.');
        self::assertNotNull($this->store->findChallenge($author, 'example.org'));
    }

    public function testTheStandingKeySetsTheSubjectTheKindAndTheClaimApart(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Granted, 'Author'));

        self::assertSame(
            hash('sha256', "member:ada\0granted\0Author"),
            $this->connection->fetchOne('SELECT standing_key FROM '.VerificationMarksTables::MARKS),
        );
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function rowsEditedByHand(): iterable
    {
        yield 'no issue' => ['issued_at', null];
        yield 'no check' => ['checked_at', null];
        yield 'a number for a claim' => ['claim', 7];
    }

    /**
     * A table whose columns lost their types and constraints, as a hand or another tool may leave it.
     */
    #[DataProvider('rowsEditedByHand')]
    public function testAMarkOfATableEditedByHandIsRefused(string $column, mixed $value): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Automated, ''));
        $this->loosen(VerificationMarksTables::MARKS);
        $this->connection->update(VerificationMarksTables::MARKS, [$column => $value], ['id' => $this->id(1)], [$column => ParameterType::INTEGER]);

        $this->expectException(StoredMarkUnreadable::class);

        $this->store->find($this->id(1));
    }

    #[DataProvider('challengesEditedByHand')]
    public function testAChallengeOfATableEditedByHandIsRefused(string $column): void
    {
        $subject = $this->subject('ada');
        $this->store->saveChallenge($this->challenge($subject, 'example.org', self::TOKEN));
        $this->loosen(VerificationMarksTables::CHALLENGES);
        $this->connection->update(VerificationMarksTables::CHALLENGES, [$column => null], ['subject_id' => 'ada']);

        $this->expectException(StoredMarkUnreadable::class);

        $this->store->findChallenge($subject, 'example.org');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function challengesEditedByHand(): iterable
    {
        yield 'no start' => ['started_at'];
        yield 'no end' => ['expires_at'];
    }

    public function testTheLibrarysWholeRound(): void
    {
        $clock = new MockClock('2026-06-01 10:00:00 UTC');
        $marks = new VerificationMarks($this->store, $clock, null, new NamedVerifiers(['verifier-1']));
        $ada = $this->subject('ada');

        $granted = $marks->grant('verifier-1', $ada, 'Author of the book');
        $marks->declareAutomated($ada);
        $challenge = $marks->startDomainProof($ada, 'example.org');
        $domain = $marks->confirmDomain($ada, 'example.org', [$challenge->proof->value()]);

        self::assertSame($granted->id, $marks->grant('verifier-1', $ada, 'Author of the book')->id);
        self::assertTrue($marks->isAutomated($ada));
        self::assertSame([$ada->key()], array_map(static fn (SubjectRef $subject): string => $subject->key(), $marks->subjectsWith(Kind::Automated)));

        $clock->modify('+31 days');

        self::assertSame([$domain->id], $this->ids($marks->dueForRecheck($clock->now()->modify('-30 days'))));

        $marks->recheckDomain($domain->id, []);
        $marks->revoke($granted->id, 'Not the author.', 'verifier-1');

        self::assertCount(1, $marks->marksOf($ada));
        self::assertCount(3, $marks->historyOf($ada));
        self::assertCount(1, $marks->exportOf('verifier-1'));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function unreadableRows(): iterable
    {
        yield 'an unknown kind' => ['kind', 'famous'];
        yield 'a subject type in capitals' => ['subject_type', 'Member'];
        yield 'a subject by email' => ['subject_id', 'ada@example.com'];
        yield 'an instant that is none' => ['issued_at', 'not an instant'];
    }

    #[DataProvider('unreadableRows')]
    public function testARowTheBundleNeverWroteIsRefused(string $column, mixed $value): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Automated, ''));
        $this->connection->update(VerificationMarksTables::MARKS, [$column => $value], ['id' => $this->id(1)]);

        try {
            $this->store->find($this->id(1));
            self::fail('An unreadable row was read.');
        } catch (StoredMarkUnreadable $storedMarkUnreadable) {
            self::assertSame('The row "'.$this->id(1).'" of phil_verification_marks is not one the bundle wrote.', $storedMarkUnreadable->getMessage());
            self::assertNotNull($storedMarkUnreadable->getPrevious());
        }
    }

    public function testAnUnreadableRowIsRefusedInAList(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Automated, ''));
        $this->connection->update(VerificationMarksTables::MARKS, ['kind' => 'famous'], ['id' => $this->id(1)]);

        $this->expectException(StoredMarkUnreadable::class);

        $this->store->marksOf($this->subject('ada'));
    }

    public function testAnUnreadableSubjectIsRefusedInTheSubjects(): void
    {
        $this->store->save($this->mark(1, 'ada', Kind::Automated, ''));
        $this->connection->update(VerificationMarksTables::MARKS, ['subject_type' => 'Member'], ['id' => $this->id(1)]);

        $this->expectException(StoredMarkUnreadable::class);
        $this->expectExceptionMessageIsOrContains('The row "subject" of phil_verification_marks is not one the bundle wrote.');

        $this->store->subjectsWith(Kind::Automated, 10, 0);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadableChallenges(): iterable
    {
        yield 'a token that is none' => ['token', 'xyz'];
        yield 'a name in capitals' => ['name', 'Proof'];
        yield 'an end that is none' => ['expires_at', 'soon'];
    }

    #[DataProvider('unreadableChallenges')]
    public function testAChallengeTheBundleNeverWroteIsRefused(string $column, string $value): void
    {
        $subject = $this->subject('ada');
        $this->store->saveChallenge($this->challenge($subject, 'example.org', self::TOKEN));
        $this->connection->update(VerificationMarksTables::CHALLENGES, [$column => $value], ['subject_id' => 'ada']);

        $this->expectException(StoredMarkUnreadable::class);
        $this->expectExceptionMessageIsOrContains('The row "member:ada example.org" of phil_verification_challenges is not one the bundle wrote.');

        $this->store->findChallenge($subject, 'example.org');
    }

    /**
     * Rebuilds the table with untyped columns, without NOT NULL: SQLite then keeps a value as it is given.
     */
    private function loosen(string $table): void
    {
        $columns = $this->connection->fetchFirstColumn('SELECT name FROM pragma_table_info(?)', [$table]);
        $this->connection->executeStatement('ALTER TABLE '.$table.' RENAME TO strict_copy');
        $this->connection->executeStatement('CREATE TABLE '.$table.' ('.implode(', ', array_filter($columns, \is_string(...))).')');
        $this->connection->executeStatement('INSERT INTO '.$table.' SELECT * FROM strict_copy');
    }

    /**
     * The place of each mark, by its number.
     *
     * @return array<int, int|null>
     */
    private function slots(): array
    {
        $slots = [];

        foreach ($this->connection->fetchAllKeyValue('SELECT id, standing_slot FROM '.VerificationMarksTables::MARKS.' ORDER BY id') as $id => $slot) {
            $slots[(int) substr(\is_string($id) ? $id : '', -3)] = is_numeric($slot) ? (int) $slot : null;
        }

        return $slots;
    }

    /**
     * A store whose connection lets the thief take places between the read and the insert.
     *
     * @return array{Connection, DbalVerificationMarksStore}
     */
    private function raced(SlotThief $thief): array
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([$thief]));

        foreach (VerificationMarksTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        return [$connection, new DbalVerificationMarksStore($connection)];
    }

    private function id(int $n): string
    {
        return '01JD5Z00000000000000000'.str_pad((string) $n, 3, '0', \STR_PAD_LEFT);
    }

    private function subject(string $id): SubjectRef
    {
        return new SubjectRef('member', $id);
    }

    private function mark(int $n, string $subject, Kind $kind, string $claim, string $at = '2026-06-01 10:00:00', ?string $issuer = null): Mark
    {
        $instant = new DateTimeImmutable($at.' UTC');

        return new Mark($this->id($n), $this->subject($subject), $kind, $claim, $issuer, $instant, $instant);
    }

    private function challenge(SubjectRef $subject, string $domain, string $token): DomainChallenge
    {
        return new DomainChallenge($subject, new DomainProof('verification-mark', $domain, $token), new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-08 10:00:00 UTC'));
    }

    /**
     * @param list<Mark> $marks
     *
     * @return list<string>
     */
    private function ids(array $marks): array
    {
        return array_map(static fn (Mark $mark): string => $mark->id, $marks);
    }

    /**
     * @param list<SubjectRef> $subjects
     *
     * @return list<string>
     */
    private function keys(array $subjects): array
    {
        return array_map(static fn (SubjectRef $subject): string => $subject->key(), $subjects);
    }
}
