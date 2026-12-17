<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\Exception\MarkLimitReached;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarks\WebAddress;
use Phil\VerificationMarksBundle\Application\Exception\StandingMarkExists;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\DbalVerificationMarksStore;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The store on a real server read from the environment: instants in UTC to the second, one standing mark per claim kept
 * by the unique index even inside the application's transaction, identifiers that differ by case or accent kept apart,
 * a claim of the longest address, the subjects grouped, fifty standing marks a subject kept by the unique index of the
 * places, the expired challenges purged, and the library's whole round.
 */
abstract class ServerStoresTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAMarkComesBackWholeInUtcToTheSecond(): void
    {
        $store = $this->store();
        $store->save(new Mark('01JD5Z0000000000000000000A', new SubjectRef('member', 'é-1'), Kind::Granted, 'Autrice du livre', 'verifier-1', new DateTimeImmutable('2026-06-01 08:30:15.75', new DateTimeZone('America/Toronto')), new DateTimeImmutable('2026-06-08 12:30:15 UTC')));

        $mark = $store->find('01JD5Z0000000000000000000A');

        self::assertNotNull($mark);
        self::assertSame('member:é-1', $mark->subject->key());
        self::assertSame('2026-06-01 12:30:15.000000 UTC', $mark->issuedAt->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-06-08 12:30:15 UTC', $mark->checkedAt->format('Y-m-d H:i:s T'));
        self::assertSame('01JD5Z0000000000000000000A', $store->findStanding(new SubjectRef('member', 'é-1'), Kind::Granted, 'Autrice du livre')?->id);
    }

    public function testTheSecondStandingMarkIsRefusedAndTheTransactionLives(): void
    {
        $store = $this->store();
        $store->save($this->mark('01JD5Z0000000000000000000A', 'ada'));

        $this->connection()->transactional(function () use ($store): void {
            try {
                $store->save($this->mark('01JD5Z0000000000000000000B', 'ada'));
                self::fail('A second standing mark was saved.');
            } catch (StandingMarkExists) {
            }

            $store->save($this->mark('01JD5Z0000000000000000000C', 'bob'));
        });

        self::assertNull($store->find('01JD5Z0000000000000000000B'));
        self::assertNotNull($store->find('01JD5Z0000000000000000000C'));
    }

    public function testIdentifiersThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $store = $this->store();
        $store->save($this->mark('01JD5Z0000000000000000000A', 'member-é'));
        $store->save($this->mark('01JD5Z0000000000000000000B', 'member-e'));
        $store->save($this->mark('01JD5Z0000000000000000000C', 'Member-E'));

        self::assertSame('01JD5Z0000000000000000000B', $store->findStanding(new SubjectRef('member', 'member-e'), Kind::Automated, '')?->id);
        self::assertCount(1, $store->marksOf(new SubjectRef('member', 'Member-E')));
        self::assertSame(['member:member-é', 'member:member-e', 'member:Member-E'], array_map(static fn (SubjectRef $subject): string => $subject->key(), $store->subjectsWith(Kind::Automated, 10, 0)));
    }

    public function testTheServerKeepsASubjectToFiftyStandingMarks(): void
    {
        $store = $this->store();

        for ($n = 10; $n < 60; ++$n) {
            $store->save(new Mark('01JD5Z00000000000000000'.$n.'A', new SubjectRef('member', 'ada'), Kind::Granted, 'Statement '.$n, 'verifier-1', new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-01 10:00:00 UTC')));
        }

        $this->connection()->transactional(function () use ($store): void {
            try {
                $store->save(new Mark('01JD5Z0000000000000000060A', new SubjectRef('member', 'ada'), Kind::Granted, 'Statement 60', 'verifier-1', new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-01 10:00:00 UTC')));
                self::fail('A fifty-first standing mark was saved.');
            } catch (MarkLimitReached) {
            }

            try {
                $this->connection()->insert(VerificationMarksTables::MARKS, [
                    'id' => '01JD5Z0000000000000000061A', 'subject_type' => 'member', 'subject_id' => 'ada', 'kind' => 'granted', 'claim' => 'Statement 61',
                    'standing_key' => str_repeat('a', 64), 'standing_slot' => 49, 'issued_at' => '2026-06-01 10:00:00', 'checked_at' => '2026-06-01 10:00:00',
                ]);
                self::fail('The server took a second standing mark in a place.');
            } catch (UniqueConstraintViolationException) {
            }
        });

        self::assertSame(50, $store->countStanding(new SubjectRef('member', 'ada')));
    }

    public function testTheExpiredChallengesArePurged(): void
    {
        $store = $this->store();
        $ada = new SubjectRef('member', 'ada');
        $proof = new DomainProof('verification-mark', 'example.org', '0123456789abcdef0123456789abcdef');
        $store->saveChallenge(new DomainChallenge($ada, $proof, new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-08 10:00:00 UTC')));

        self::assertSame(0, $store->purgeExpiredChallenges(new DateTimeImmutable('2026-06-08 09:59:59 UTC')));
        self::assertSame(1, $store->purgeExpiredChallenges(new DateTimeImmutable('2026-06-08 06:00:00', new DateTimeZone('America/Toronto'))));
        self::assertNull($store->findChallenge($ada, 'example.org'));
    }

    public function testAClaimOfTheLongestAddress(): void
    {
        $store = $this->store();
        $site = 'https://example.org/'.str_repeat('a', WebAddress::MAX_LENGTH - 20);
        $store->save(new Mark('01JD5Z0000000000000000000A', new SubjectRef('member', 'ada'), Kind::Link, $site, null, new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-01 10:00:00 UTC'), $site));

        self::assertSame($site, $store->findStanding(new SubjectRef('member', 'ada'), Kind::Link, $site)?->claim);
    }

    public function testTheLibrarysWholeRound(): void
    {
        $clock = new MockClock('2026-06-01 10:00:00 UTC');
        $marks = new VerificationMarks($this->store(), $clock, null, new NamedVerifiers(['verifier-1']));
        $ada = new SubjectRef('member', 'ada');

        $granted = $marks->grant('verifier-1', $ada, 'Author of the book');
        $challenge = $marks->startDomainProof($ada, 'example.org');
        $domain = $marks->confirmDomain($ada, 'example.org', [$challenge->proof->value()]);
        $clock->modify('+31 days');

        self::assertSame([$domain->id], array_map(static fn (Mark $mark): string => $mark->id, $marks->dueForRecheck($clock->now()->modify('-30 days'))));

        $marks->recheckDomain($domain->id, [$challenge->proof->value()]);
        $marks->revoke($granted->id, 'Not the author.', 'verifier-1');
        $marks->forgetMember('verifier-1');

        self::assertSame([], $marks->exportOf('verifier-1'));
        self::assertCount(1, $marks->marksOf($ada));

        $marks->forgetSubject($ada);

        self::assertSame([], $marks->historyOf($ada));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $manager = $connection->createSchemaManager();

        foreach ([VerificationMarksTables::MARKS, VerificationMarksTables::CHALLENGES] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        foreach (VerificationMarksTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }

    private function store(): DbalVerificationMarksStore
    {
        return new DbalVerificationMarksStore($this->connection());
    }

    private function mark(string $id, string $member): Mark
    {
        return new Mark($id, new SubjectRef('member', $member), Kind::Automated, '', null, new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-01 10:00:00 UTC'));
    }
}
