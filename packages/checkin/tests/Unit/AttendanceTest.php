<?php

declare(strict_types=1);

namespace Phil\Checkin\Tests\Unit;

use DateTimeImmutable;
use Phil\Checkin\Attendance;
use Phil\Checkin\CheckIn;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\DeviceId;
use Phil\Checkin\Direction;
use Phil\Checkin\Exception\InvalidCheckin;
use Phil\Checkin\ScanId;
use Phil\Checkin\ScanOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Attendance::class)]
final class AttendanceTest extends TestCase
{
    public function testACredentialNeverScannedHasNoEntry(): void
    {
        $none = Attendance::none();

        self::assertSame(0, $none->version);
        self::assertSame(0, $none->entries);
        self::assertFalse($none->inside);
        self::assertNull($none->lastEntryAt);
    }

    public function testAKeptAttendanceIsRestored(): void
    {
        $at = new DateTimeImmutable('2026-11-08 10:00');
        $attendance = Attendance::restore(3, 2, true, $at);

        self::assertSame(3, $attendance->version);
        self::assertSame(2, $attendance->entries);
        self::assertTrue($attendance->inside);
        self::assertSame($at, $attendance->lastEntryAt);
        self::assertSame(2, Attendance::restore(2, 2, false, $at)->entries);
        self::assertSame(4, Attendance::restore(4, 0, false, null)->version);
    }

    /**
     * @return iterable<string, array{int, int, bool, ?DateTimeImmutable}>
     */
    public static function impossible(): iterable
    {
        $at = new DateTimeImmutable('2026-11-08 10:00');

        yield 'negative entries' => [0, -1, false, null];
        yield 'more entries than check-ins' => [1, 2, false, $at];
        yield 'entries without a last entry' => [1, 1, false, null];
        yield 'a last entry without entries' => [1, 0, false, $at];
        yield 'inside without an entry' => [1, 0, true, null];
    }

    #[DataProvider('impossible')]
    public function testAnImpossibleAttendanceIsRefused(int $version, int $entries, bool $inside, ?DateTimeImmutable $lastEntryAt): void
    {
        $this->expectException(InvalidCheckin::class);
        $this->expectExceptionMessageIsOrContains('An attendance counts its entries among its check-ins, has a last entry once it has one, and is inside only after an entry.');

        Attendance::restore($version, $entries, $inside, $lastEntryAt);
    }

    #[TestWith([ScanOutcome::NotYetValid])]
    #[TestWith([ScanOutcome::Expired])]
    public function testARefusalChangesNothing(ScanOutcome $outcome): void
    {
        $attendance = Attendance::restore(1, 1, true, new DateTimeImmutable('2026-11-08 09:00'));

        self::assertSame($attendance, $attendance->after($this->checkIn($outcome, Direction::In, $attendance)));
    }

    public function testAnAdmissionCountsAnEntryAndPutsTheHolderInside(): void
    {
        $checkIn = $this->checkIn(ScanOutcome::Admitted, Direction::In, Attendance::none());
        $after = Attendance::none()->after($checkIn);

        self::assertSame(1, $after->version);
        self::assertSame(1, $after->entries);
        self::assertTrue($after->inside);
        self::assertSame($checkIn->scannedAt, $after->lastEntryAt);
    }

    public function testACheckOutLetsTheHolderOutAndKeepsTheirEntries(): void
    {
        $lastEntry = new DateTimeImmutable('2026-11-08 09:00');
        $inside = Attendance::restore(1, 1, true, $lastEntry);
        $after = $inside->after($this->checkIn(ScanOutcome::CheckedOut, Direction::Out, $inside));

        self::assertSame(2, $after->version);
        self::assertSame(1, $after->entries);
        self::assertFalse($after->inside);
        self::assertSame($lastEntry, $after->lastEntryAt);
    }

    private function checkIn(ScanOutcome $outcome, Direction $direction, Attendance $seen): CheckIn
    {
        $at = new DateTimeImmutable('2026-11-08 10:00');

        return CheckIn::decided(ScanId::of('s1'), Credential::of('T-1'), CheckpointId::of('hall'), $direction, $outcome, DeviceId::of('d1'), $at, $at, $seen);
    }

    public function testAnEntryRefusedToAHolderInsideIsKeptAsTurnedAway(): void
    {
        $inside = Attendance::restore(3, 2, true, $this->at(10), $this->at(5), null, true);
        $after = $inside->after($this->offline(ScanOutcome::AlreadyAdmitted, 20, $inside));

        self::assertEquals(Attendance::restore(3, 2, true, $this->at(10), $this->at(5), $this->at(20), true), $after);
    }

    public function testAnEntryRefusedToAHolderOutsideIsKeptOnlyWhenTheLedgerWouldAdmitIt(): void
    {
        $outside = Attendance::restore(2, 1, false, $this->at(0), $this->at(10), null, true);

        self::assertSame($outside, $outside->after($this->offline(ScanOutcome::AlreadyAdmitted, 20, $outside)));
        self::assertTrue($outside->after($this->offline(ScanOutcome::AlreadyAdmitted, 20, $outside, ScanOutcome::Admitted))->toVerify);
    }

    public function testTheLatestInstantsAreKeptWhateverTheOrderRecorded(): void
    {
        $attendance = Attendance::none();

        foreach ([[ScanOutcome::Admitted, 30], [ScanOutcome::Admitted, 10], [ScanOutcome::AlreadyAdmitted, 25], [ScanOutcome::AlreadyAdmitted, 15], [ScanOutcome::CheckedOut, 20], [ScanOutcome::CheckedOut, 5]] as [$outcome, $minute]) {
            $attendance = $attendance->after($this->offline($outcome, $minute, $attendance));
        }

        self::assertEquals(Attendance::restore(4, 2, false, $this->at(30), $this->at(20), $this->at(25), true), $attendance);
    }

    /**
     * @return iterable<string, array{bool, int, ?int, ?int, bool, bool}>
     */
    public static function orders(): iterable
    {
        yield 'out after the entry' => [false, 10, 20, null, true, false];
        yield 'out before the entry' => [false, 20, 10, null, true, true];
        yield 'out at the instant of the entry' => [false, 10, 10, null, true, true];
        yield 'out before an entry refused' => [false, 10, 20, 30, true, true];
        yield 'out after an entry refused' => [false, 10, 30, 20, true, false];
        yield 'out online, the order recorded is the true one' => [false, 20, 10, null, false, false];
        yield 'in after the exit' => [true, 20, 10, null, true, false];
        yield 'in before the exit' => [true, 10, 20, null, true, true];
        yield 'in at the instant of the exit' => [true, 10, 10, null, true, true];
        yield 'in online' => [true, 10, 20, null, false, false];
        yield 'an entry refused leaves a holder inside' => [true, 20, 10, 30, true, false];
        yield 'no exit known' => [false, 10, null, null, true, false];
    }

    #[DataProvider('orders')]
    public function testAnAttendanceIsToVerifyWhenTheInstantsContradictTheLastCheckInMadeOffline(bool $inside, int $entry, ?int $exit, ?int $turnedAway, bool $offline, bool $toVerify): void
    {
        $attendance = Attendance::restore(2, 1, $inside, $this->at($entry), null === $exit ? null : $this->at($exit), null === $turnedAway ? null : $this->at($turnedAway), $offline);

        self::assertSame($toVerify, $attendance->toVerify);
        self::assertSame($inside, $attendance->inside);
    }

    public function testACheckOutNobodyCameInForIsNotToVerify(): void
    {
        self::assertFalse(Attendance::restore(1, 0, false, null, $this->at(10), null, true)->toVerify);
    }

    public function testAStoreThatDoesNotSayTheLastCheckInWasMadeOfflineHasNothingToVerify(): void
    {
        self::assertFalse(Attendance::restore(2, 1, false, $this->at(20), $this->at(10))->toVerify);
        self::assertFalse(Attendance::none()->lastOffline);
    }

    public function testALastExitNeedsACheckOut(): void
    {
        $this->expectException(InvalidCheckin::class);
        $this->expectExceptionMessageIsOrContains('An attendance has a last exit only once a check-out is among its check-ins.');

        Attendance::restore(1, 1, true, $this->at(0), $this->at(10));
    }

    private function at(int $minute): DateTimeImmutable
    {
        return new DateTimeImmutable(\sprintf('2026-11-08 09:%02d', $minute));
    }

    private function offline(ScanOutcome $outcome, int $minute, Attendance $seen, ?ScanOutcome $conflict = null): CheckIn
    {
        $direction = ScanOutcome::CheckedOut === $outcome ? Direction::Out : Direction::In;

        return CheckIn::decided(ScanId::of('s'.$minute), Credential::of('T-1'), CheckpointId::of('hall'), $direction, $outcome, DeviceId::of('d1'), $this->at($minute), $this->at(59), $seen, true, $conflict);
    }

    /**
     * @return iterable<string, array{ScanOutcome, Direction, bool, int, bool}>
     */
    public static function refusedExits(): iterable
    {
        yield 'a revoked credential' => [ScanOutcome::Revoked, Direction::Out, true, 20, true];
        yield 'the wrong door' => [ScanOutcome::WrongCheckpoint, Direction::Out, true, 20, true];
        yield 'at the instant of the entry' => [ScanOutcome::Revoked, Direction::Out, true, 10, true];
        yield 'before the last entry, synchronised late' => [ScanOutcome::WrongCheckpoint, Direction::Out, true, 5, false];
        yield 'an entry refused' => [ScanOutcome::Revoked, Direction::In, true, 20, false];
        yield 'an entry refused at the wrong door' => [ScanOutcome::WrongCheckpoint, Direction::In, true, 20, false];
        yield 'nobody inside' => [ScanOutcome::Revoked, Direction::Out, false, 20, false];
    }

    #[DataProvider('refusedExits')]
    public function testAnExitRefusedToAHolderInsideLeavesTheirPresenceToVerify(ScanOutcome $outcome, Direction $direction, bool $inside, int $minute, bool $toVerify): void
    {
        $seen = Attendance::restore($inside ? 1 : 2, 1, $inside, $this->at(10), $inside ? null : $this->at(15));
        $after = $seen->after($this->refusal($outcome, $direction, $minute, $seen));

        self::assertSame($toVerify, $after->toVerify);
        self::assertSame([$inside, 1, $seen->version], [$after->inside, $after->entries, $after->version]);
        self::assertEquals(Direction::Out === $direction ? $this->at($minute) : null, $after->exitRefusedAt);
    }

    public function testTheLatestRefusedExitIsKeptUntilTheHolderComesInOrLeaves(): void
    {
        $inside = Attendance::restore(1, 1, true, $this->at(10));
        $refused = $inside->after($this->refusal(ScanOutcome::WrongCheckpoint, Direction::Out, 20, $inside));
        $refused = $refused->after($this->refusal(ScanOutcome::Revoked, Direction::Out, 12, $refused));

        self::assertEquals(Attendance::restore(1, 1, true, $this->at(10), exitRefusedAt: $this->at(20)), $refused);
        self::assertTrue($refused->after($this->offline(ScanOutcome::AlreadyAdmitted, 25, $refused))->toVerify);
        self::assertFalse($refused->after($this->offline(ScanOutcome::Admitted, 30, $refused))->toVerify);
        self::assertFalse($refused->after($this->offline(ScanOutcome::CheckedOut, 30, $refused))->toVerify);
    }

    private function refusal(ScanOutcome $outcome, Direction $direction, int $minute, Attendance $seen): CheckIn
    {
        return CheckIn::decided(ScanId::of('refused'), Credential::of('T-1'), CheckpointId::of('hall'), $direction, $outcome, DeviceId::of('d1'), $this->at($minute), $this->at(59), $seen);
    }
}
