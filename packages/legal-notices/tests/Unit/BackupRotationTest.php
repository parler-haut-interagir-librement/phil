<?php

declare(strict_types=1);

namespace Phil\LegalNotices\Tests\Unit;

use Phil\LegalNotices\BackupRotation;
use Phil\LegalNotices\ChainedRetentionDurations;
use Phil\LegalNotices\Contract\RetentionDurations;
use Phil\LegalNotices\Exception\InvalidLegalNotice;
use Phil\LegalNotices\RetentionDuration;
use Phil\LegalNotices\RetentionKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BackupRotation::class)]
#[CoversClass(ChainedRetentionDurations::class)]
final class BackupRotationTest extends TestCase
{
    /**
     * @return iterable<string, array{BackupRotation, string}>
     */
    public static function rotations(): iterable
    {
        yield 'grandfather-father-son, daily backups' => [new BackupRotation(3, 7, 4, 12), 'P12M'];
        yield 'the last backups only, daily' => [new BackupRotation(last: 10), 'P10D'];
        yield 'the last backups only, every six hours' => [new BackupRotation(last: 8, interval: 'PT6H'), 'PT48H'];
        yield 'days and weeks: the weeks are longer' => [new BackupRotation(daily: 14, weekly: 3), 'P3W'];
        yield 'days and weeks: the days are longer' => [new BackupRotation(daily: 30, weekly: 4), 'P30D'];
        yield 'daily backups taken weekly' => [new BackupRotation(daily: 7, interval: 'P1W'), 'P7W'];
        yield 'monthly backups taken every two months' => [new BackupRotation(monthly: 6, interval: 'P2M'), 'P12M'];
        yield 'the last backups outlast the months' => [new BackupRotation(last: 400, monthly: 12), 'P400D'];
        yield 'an interval of several parts' => [new BackupRotation(last: 2, interval: 'P1DT12H'), 'P2DT24H'];
        yield 'an interval of every part' => [new BackupRotation(last: 2, interval: 'P1Y1M1W1DT1H1M1S'), 'P2Y2M2W2DT2H2M2S'];
        yield 'one month against thirty-one days, the first kept' => [new BackupRotation(last: 31, monthly: 1), 'P31D'];
        yield 'a daily rule equal to the interval' => [new BackupRotation(daily: 5, interval: 'P1D'), 'P5D'];
        yield 'a weekly rule as long as the interval, written in its own unit' => [new BackupRotation(weekly: 4, interval: 'P7D'), 'P4W'];
    }

    #[DataProvider('rotations')]
    public function testTheLongestBackupIsTheLongestRule(BackupRotation $rotation, string $longest): void
    {
        self::assertSame($longest, $rotation->longest());

        $retention = $rotation->retention('backups', 'Backups', ['fr' => 'Sauvegardes']);
        self::assertSame(RetentionKind::Fixed, $retention->kind);
        self::assertSame($longest, $retention->duration);
        self::assertSame('backups', $retention->id);
        self::assertSame('Sauvegardes', $retention->label('fr_CA'));
        self::assertSame('Backups', $retention->label('en'));
    }

    public function testARotationThatRemovesNoneKeepsTheBackupsWithNoSetEnd(): void
    {
        $rotation = new BackupRotation();

        self::assertNull($rotation->longest());
        $retention = $rotation->retention('backups', 'Backups');
        self::assertSame(RetentionKind::Indefinite, $retention->kind);
        self::assertNull($retention->duration);
    }

    public function testTheDefaultsAreNoRuleAndADailyInterval(): void
    {
        $rotation = new BackupRotation();

        self::assertSame([0, 0, 0, 0, 'P1D'], [$rotation->last, $rotation->daily, $rotation->weekly, $rotation->monthly, $rotation->interval]);
    }

    /**
     * @return iterable<string, array{callable(): BackupRotation, string}>
     */
    public static function badRotations(): iterable
    {
        yield 'a negative last' => [static fn (): BackupRotation => new BackupRotation(last: -1), 'backup_rotation'];
        yield 'a negative day' => [static fn (): BackupRotation => new BackupRotation(daily: -1), 'backup_rotation'];
        yield 'a negative week' => [static fn (): BackupRotation => new BackupRotation(weekly: -1), 'backup_rotation'];
        yield 'a negative month' => [static fn (): BackupRotation => new BackupRotation(monthly: -1), 'backup_rotation'];
        yield 'an interval that is no duration' => [static fn (): BackupRotation => new BackupRotation(interval: 'daily'), 'duration'];
        yield 'an interval of nothing' => [static fn (): BackupRotation => new BackupRotation(interval: 'P0D'), 'zero_duration'];
    }

    /**
     * @param callable(): BackupRotation $rotation
     */
    #[DataProvider('badRotations')]
    public function testABadRotationIsRefused(callable $rotation, string $reason): void
    {
        try {
            $rotation();
            self::fail('The rotation must be refused.');
        } catch (InvalidLegalNotice $invalidLegalNotice) {
            self::assertSame($reason, $invalidLegalNotice->reason);
        }
    }

    public function testANegativeCountIsNamed(): void
    {
        $this->expectExceptionMessageIsOrContains('A rotation keeps zero or more backups by each rule.');

        new BackupRotation(last: -1);
    }

    public function testASpanTooLongToWriteIsRefused(): void
    {
        $this->expectException(InvalidLegalNotice::class);
        $this->expectExceptionMessageIsOrContains('"P10000D" is not an ISO 8601 duration');

        new BackupRotation(last: 10000)->longest();
    }

    public function testTheSourcesAreListedOneAfterTheOther(): void
    {
        $chain = new ChainedRetentionDurations([
            $this->source(new RetentionDuration('R-1', 'Accounts', RetentionKind::Fixed, 'P1Y'), new RetentionDuration('R-2', 'Logs', RetentionKind::Fixed, 'P90D')),
            $this->source(new BackupRotation(monthly: 12)->retention('backups', 'Backups')),
            $this->source(),
        ]);

        self::assertSame(['R-1', 'R-2', 'backups'], array_map(static fn (RetentionDuration $duration): string => $duration->id, $chain->durations()));
    }

    public function testTwoPeriodsOfTheSameNameAreRefused(): void
    {
        $chain = new ChainedRetentionDurations([
            $this->source(new RetentionDuration('backups', 'Backups', RetentionKind::Fixed, 'P1Y')),
            $this->source(new BackupRotation(monthly: 12)->retention('backups', 'Backups')),
        ]);

        try {
            $chain->durations();
            self::fail('Two periods of one name must be refused.');
        } catch (InvalidLegalNotice $invalidLegalNotice) {
            self::assertSame('duplicate_retention', $invalidLegalNotice->reason);
            self::assertSame('Two retention periods are named "backups".', $invalidLegalNotice->getMessage());
        }
    }

    private function source(RetentionDuration ...$durations): RetentionDurations
    {
        return new readonly class(array_values($durations)) implements RetentionDurations {
            /**
             * @param list<RetentionDuration> $durations
             */
            public function __construct(private array $durations)
            {
            }

            public function durations(): array
            {
                return $this->durations;
            }
        };
    }
}
