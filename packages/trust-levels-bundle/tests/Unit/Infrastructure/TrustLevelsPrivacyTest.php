<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\TrustLevels\Pin;
use Phil\TrustLevels\PinKind;
use Phil\TrustLevels\PseudonymRecord;
use Phil\TrustLevels\TrustState;
use Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalPseudonymStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalTrustStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;
use Phil\TrustLevelsBundle\Infrastructure\Privacy\TrustLevelsPrivacy;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\RecordingLocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustLevelsPrivacy::class)]
final class TrustLevelsPrivacyTest extends TestCase
{
    private Connection $connection;

    private DbalTrustStore $levels;

    private DbalPseudonymStore $pseudonyms;

    private RecordingLocks $locks;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (TrustTables::configure(Schema::editor()->create(), 'app_trust_')->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->levels = new DbalTrustStore($this->connection, 'app_trust_');
        $this->pseudonyms = new DbalPseudonymStore($this->connection, 'app_trust_');
        $this->locks = new RecordingLocks();
    }

    public function testTheModule(): void
    {
        self::assertSame('trust_levels', $this->privacy()->module()->value);
        self::assertSame(TrustLevelsPrivacy::MODULE, $this->privacy()->module()->value);
    }

    public function testTheExportGivesWhereTheMemberStandsTheirPinsAndTheirPseudonymsWithoutNamingAnyoneElse(): void
    {
        $this->world();

        self::assertSame([
            'level' => [
                'level' => 'basic',
                'since' => '2026-06-01T00:00:00+00:00',
                'failing_since' => '2026-06-04T00:00:00+00:00',
                'pin' => ['kind' => 'restricted', 'level' => 'basic', 'reason' => 'Spam', 'at' => '2026-06-03T00:00:00+00:00'],
            ],
            'pins_set' => [
                ['kind' => 'granted', 'level' => 'member', 'reason' => 'Runs the study group', 'at' => '2026-06-02T00:00:00+00:00'],
            ],
            'pseudonyms' => [
                ['context' => 'course:intro', 'handle' => 'p-0000000000000000000c', 'since' => '2026-06-03T08:00:00+00:00'],
                ['context' => 'forum/2', 'handle' => 'p-0000000000000000000a', 'since' => '2026-06-02T08:00:00+00:00'],
            ],
        ], $this->privacy()->export(DataSubject::fromString('member-1')));
    }

    public function testTheExportOfAMemberWithoutAPinOrAGraceSaysSo(): void
    {
        $this->levels->save(new TrustState('member-1', 'member', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));

        self::assertSame(
            ['level' => ['level' => 'member', 'since' => '2026-06-01T00:00:00+00:00', 'failing_since' => null, 'pin' => null]],
            $this->privacy()->export(DataSubject::fromString('member-1')),
        );
    }

    public function testTheExportOfAMemberWhoOnlySetPinsHoldsThemAlone(): void
    {
        $this->world();

        self::assertSame(['pins_set'], array_keys($this->privacy()->export(DataSubject::fromString('moderator-1'))));
    }

    public function testTheExportOfAMemberTheTablesDoNotKnowIsEmpty(): void
    {
        $this->world();

        self::assertSame([], $this->privacy()->export(DataSubject::fromString('member-9')));
        self::assertSame([], $this->privacy()->export(DataSubject::fromString('Member-1')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function subjectsNoMemberHas(): iterable
    {
        yield 'an e-mail address' => ['member-1@example.com'];
        yield 'too long' => [str_repeat('m', 192)];
    }

    #[DataProvider('subjectsNoMemberHas')]
    public function testASubjectNoMemberCanHaveHoldsNothingAndErasesNothing(string $subject): void
    {
        $this->world();
        $this->connection->insert('app_trust_member', ['member' => $subject, 'level' => 'basic', 'since' => '2026-06-01 00:00:00']);

        self::assertSame([], $this->privacy()->export(DataSubject::fromString($subject)));

        $report = $this->privacy()->erase(DataSubject::fromString($subject));

        self::assertSame('trust_levels', $report->module->value);
        self::assertSame([], $this->locks->members);
        self::assertEquals(4, $this->connection->fetchOne('SELECT COUNT(*) FROM app_trust_member'));
    }

    public function testTheErasureDeletesTheRowAndThePseudonymsUnderTheLockAndUnnamesThePinsSet(): void
    {
        $this->world();
        $this->levels->save(new TrustState('moderator-1', 'leader', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        $this->pseudonyms->add(new PseudonymRecord('p-0000000000000000000e', 'forum/2', 'moderator-1', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));

        $report = $this->privacy()->erase(DataSubject::fromString('moderator-1'));

        self::assertSame(['moderator-1'], $this->locks->members);
        self::assertNull($this->levels->find('moderator-1'));
        self::assertSame([], $this->pseudonyms->of('moderator-1'));
        self::assertSame(DbalTrustStore::ERASED, $this->levels->find('member-2')?->pin?->by);
        self::assertSame('moderator-2', $this->levels->find('member-1')?->pin?->by);
        self::assertCount(2, $this->pseudonyms->of('member-1'));
        self::assertSame('trust_levels', $report->module->value);
        self::assertSame([
            'app_trust_member' => ErasureEffect::Deleted,
            'app_trust_member.pin_by' => ErasureEffect::Redacted,
            'app_trust_pseudonym' => ErasureEffect::Deleted,
        ], $report->effects);
    }

    public function testTheErasureRunsInsideTheLock(): void
    {
        $this->world();
        $locks = new class($this->levels, $this->pseudonyms) implements MemberLocksInterface {
            /** @var list<array{bool, int}> */
            public array $seen = [];

            public function __construct(
                private readonly DbalTrustStore $levels,
                private readonly DbalPseudonymStore $pseudonyms,
            ) {
            }

            #[Override]
            public function synchronized(string $member, Closure $work): mixed
            {
                $this->seen[] = [$this->levels->find($member) instanceof TrustState, \count($this->pseudonyms->of($member))];
                $result = $work();
                $this->seen[] = [$this->levels->find($member) instanceof TrustState, \count($this->pseudonyms->of($member))];

                return $result;
            }
        };

        new TrustLevelsPrivacy($this->levels, $this->pseudonyms, $locks, 'app_trust_')->erase(DataSubject::fromString('member-1'));

        self::assertSame([[true, 2], [false, 0]], $locks->seen, 'The row and the pseudonyms go while the lock is held.');
    }

    public function testTheErasureCanBeReplayedAndReportsTheSame(): void
    {
        $this->world();
        $privacy = $this->privacy();

        $first = $privacy->erase(DataSubject::fromString('member-1'));
        $second = $privacy->erase(DataSubject::fromString('member-1'));

        self::assertEquals($first, $second);
        self::assertSame([], $privacy->export(DataSubject::fromString('member-1')));
        self::assertSame(['member-1', 'member-1'], $this->locks->members);
    }

    public function testTheDefaultsAreTheDefaultTablesWithoutLocks(): void
    {
        foreach (TrustTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $levels = new DbalTrustStore($this->connection);
        $levels->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));

        $report = new TrustLevelsPrivacy($levels, new DbalPseudonymStore($this->connection))->erase(DataSubject::fromString('member-1'));

        self::assertNull($levels->find('member-1'));
        self::assertSame(['phil_trust_member', 'phil_trust_member.pin_by', 'phil_trust_pseudonym'], array_keys($report->effects));
    }

    private function privacy(): TrustLevelsPrivacy
    {
        return new TrustLevelsPrivacy($this->levels, $this->pseudonyms, $this->locks, 'app_trust_');
    }

    /**
     * Member 1, restricted by moderator 2 and in their grace, wears two pseudonyms and pinned member 2; member 2 wears
     * one.
     */
    private function world(): void
    {
        $this->levels->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), new DateTimeImmutable('2026-06-04 00:00:00 UTC'), new Pin(PinKind::Restricted, 'basic', 'moderator-2', 'Spam', new DateTimeImmutable('2026-06-03 00:00:00 UTC'))));
        $this->levels->save(new TrustState('member-2', 'member', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Granted, 'member', 'moderator-1', 'Runs the study group', new DateTimeImmutable('2026-06-02 00:00:00 UTC'))));
        $this->levels->save(new TrustState('member-3', 'member', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Granted, 'member', 'member-1', 'Runs the study group', new DateTimeImmutable('2026-06-02 00:00:00 UTC'))));

        $this->pseudonyms->add(new PseudonymRecord('p-0000000000000000000a', 'forum/2', 'member-1', new DateTimeImmutable('2026-06-02 08:00:00 UTC')));
        $this->pseudonyms->add(new PseudonymRecord('p-0000000000000000000c', 'course:intro', 'member-1', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));
        $this->pseudonyms->add(new PseudonymRecord('p-0000000000000000000d', 'forum/2', 'member-2', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));
    }
}
