<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Phil\Shifts\Clearance\Attestation;
use Phil\Shifts\Clearance\BackgroundCheck;
use Phil\Shifts\Clearance\CheckResult;
use Phil\Shifts\Clearance\ExpiryNotice;
use Phil\Shifts\Clearance\Requirements;
use Phil\Shifts\Exception\InvalidDocument;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Exception\ShiftRefused;
use Phil\Shifts\Roster\Place;
use Phil\Shifts\Roster\PlaceStatus;
use Phil\Shifts\Shift\AssignmentMode;
use Phil\Shifts\Swap\SwapStatus;
use Phil\ShiftsBundle\Application\Attestations;
use Phil\ShiftsBundle\Application\Rosters;
use Phil\ShiftsBundle\Application\SwapBoard;
use Phil\ShiftsBundle\Infrastructure\Console\AttestationsCommand;
use Phil\ShiftsBundle\Infrastructure\Doctrine\DbalClearanceRepository;
use Phil\ShiftsBundle\Infrastructure\Doctrine\Json;
use Phil\ShiftsBundle\Infrastructure\Doctrine\ShiftsTables;
use Phil\ShiftsBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(Attestations::class)]
#[CoversClass(Rosters::class)]
#[CoversClass(SwapBoard::class)]
#[CoversClass(DbalClearanceRepository::class)]
#[CoversClass(AttestationsCommand::class)]
#[CoversClass(Json::class)]
#[CoversClass(ShiftsTables::class)]
final class AttestationsTest extends TestCase
{
    private const array AID = ['first-aid'];

    public function testARoleIsRefusedWithoutAValidAttestationWhicheverWayTheVolunteerJoins(): void
    {
        $stage = $this->stage();
        $stage->rosters->plan(Stage::desk('aid', role: 'first-aid'));
        $stage->rosters->plan(Stage::desk('aid-pm', '13:00:00', '16:00:00', role: 'first-aid'));
        $stage->rosters->plan(Stage::desk('aid-pool', '17:00:00', '18:00:00', 1, 0, AssignmentMode::Interest, 'first-aid'));
        $stage->attestations->record('bob', 'first-aid-card', $this->day('2026-01-01'), $this->day('2028-01-01'));
        $stage->rosters->signUp('aid-pm', 'bob', self::AID);

        $offer = $stage->swaps->offer('aid-pm', 'bob', '');

        self::assertSame(['first-aid-card'], $stage->attestations->missing('ada', Stage::desk('aid', role: 'first-aid')));
        self::assertFalse($stage->attestations->mayJoin('ada', Stage::desk('aid', role: 'first-aid')));
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn (): mixed => $stage->rosters->signUp('aid', 'ada', self::AID));
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn (): mixed => $stage->rosters->expressInterest('aid-pool', 'ada', self::AID));
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn (): mixed => $stage->rosters->assign('aid', 'ada', 'grace'));
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn (): mixed => $stage->swaps->take($offer->id, 'ada', self::AID));

        // One that expires before the end of the shift does not do either.
        $stage->attestations->record('ada', 'first-aid-card', $this->day('2024-01-01'), Stage::at('11:59:59'));
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn (): mixed => $stage->rosters->signUp('aid', 'ada', self::AID));

        $stage->attestations->record('ada', 'first-aid-card', $this->day('2024-01-01'), Stage::at('16:00:00'));
        self::assertSame([], $stage->attestations->missing('ada', Stage::desk('aid', role: 'first-aid')));
        self::assertTrue($stage->attestations->mayJoin('ada', Stage::desk('aid', role: 'first-aid')));
        self::assertSame(PlaceStatus::Confirmed, $stage->rosters->signUp('aid', 'ada', self::AID)->statusOf('ada'));
        self::assertSame(SwapStatus::Completed, $stage->swaps->take($offer->id, 'ada', self::AID)->status);
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn (): mixed => $stage->rosters->expressInterest('aid-pool', 'ada', self::AID));
    }

    public function testTheAllocationLeavesOutWhoLacksAnAttestation(): void
    {
        $stage = $this->stage();
        $stage->rosters->plan(Stage::desk('aid-pool', '17:00:00', '18:00:00', 2, 0, AssignmentMode::Interest, 'first-aid'));

        foreach (['cy', 'dee'] as $volunteer) {
            $stage->attestations->record($volunteer, 'first-aid-card', $this->day('2026-01-01'), $this->day('2028-01-01'));
            $stage->rosters->expressInterest('aid-pool', $volunteer, self::AID);
        }

        self::assertTrue($stage->attestations->revoke('cy', 'first-aid-card'));
        self::assertFalse($stage->attestations->revoke('cy', 'first-aid-card'));
        $allocated = $stage->rosters->allocate('aid-pool');

        self::assertSame(['dee'], array_map(static fn (Place $place): string => $place->volunteer, $allocated->confirmed()));
        self::assertSame(['cy'], array_map(static fn (Place $place): string => $place->volunteer, $allocated->interested()));
    }

    public function testARoleWithMinorsIsRefusedWithoutABackgroundCheckClearedAndRecent(): void
    {
        $stage = $this->stage();
        $stage->rosters->plan(Stage::desk('kids', capacity: 3, role: 'youth'));

        $youth = ['youth'];

        $this->assertRefused(ShiftRefused::BACKGROUND_CHECK_REQUIRED, static fn (): mixed => $stage->rosters->signUp('kids', 'ada', $youth));
        $this->assertRefused(ShiftRefused::BACKGROUND_CHECK_REQUIRED, static fn (): mixed => $stage->rosters->assign('kids', 'ada', 'grace'));

        $stage->attestations->recordCheck('ada', $this->day('2025-03-01'), CheckResult::NotCleared);
        $this->assertRefused(ShiftRefused::BACKGROUND_CHECK_REQUIRED, static fn (): mixed => $stage->rosters->signUp('kids', 'ada', $youth));
        self::assertSame(['background-check'], $stage->attestations->missing('ada', Stage::desk('kids', role: 'youth')));

        // Older than the 36 months of the policy by the end of the shift.
        $stage->attestations->recordCheck('bob', new DateTimeImmutable('2023-11-28T11:59:59Z'), CheckResult::Cleared);
        $this->assertRefused(ShiftRefused::BACKGROUND_CHECK_REQUIRED, static fn (): mixed => $stage->rosters->signUp('kids', 'bob', $youth));

        $check = $stage->attestations->recordCheck('ada', $this->day('2025-03-01'), CheckResult::Cleared);
        self::assertEquals($check, $stage->attestations->checkOf('ada'));
        self::assertSame(PlaceStatus::Confirmed, $stage->rosters->signUp('kids', 'ada', $youth)->statusOf('ada'));
        self::assertNull($stage->attestations->checkOf('cy'));

        $stage->attestations->recordCheck('cy', $stage->clock->now(), CheckResult::Cleared);
        self::assertSame('grace', $stage->rosters->assign('kids', 'cy', 'grace')->confirmed()[1]->assignedBy);

        try {
            $stage->attestations->recordCheck('dee', $stage->clock->now()->modify('+1 second'), CheckResult::Cleared);
            self::fail('A check of the future is refused.');
        } catch (InvalidShift $invalidShift) {
            self::assertSame('A background check is recorded once it was made.', $invalidShift->getMessage());
            self::assertNull($stage->attestations->checkOf('dee'));
        }
    }

    public function testAShiftThatAsksNothingNeverReadsTheAttestations(): void
    {
        $stage = $this->stage();
        $stage->rosters->plan(Stage::desk());
        $stage->rosters->plan(Stage::desk('pool', '17:00:00', '18:00:00', 1, 0, AssignmentMode::Interest, 'cashier'));
        $stage->connection->executeStatement('DROP TABLE '.ShiftsTables::ATTESTATIONS);
        $stage->connection->executeStatement('DROP TABLE '.ShiftsTables::CHECKS);

        self::assertSame([], $stage->attestations->missing('ada', Stage::desk()));
        self::assertSame(PlaceStatus::Confirmed, $stage->rosters->signUp('desk-am', 'ada', [])->statusOf('ada'));
        $stage->rosters->expressInterest('pool', 'bob', ['cashier']);
        self::assertSame(PlaceStatus::Confirmed, $stage->rosters->allocate('pool')->statusOf('bob'));
    }

    public function testAnAttestationIsRecordedRenewedAndRevoked(): void
    {
        $requirements = new Requirements(['first-aid' => ['first-aid-card']]);
        $stage = new Stage(requirements: $requirements);

        self::assertSame($requirements, $stage->attestations->requirements());
        $recorded = $stage->attestations->record('ada', 'first-aid-card', $this->day('2025-01-01'), $this->day('2027-01-01'));
        $stage->attestations->record('ada', 'cpr', $this->day('2025-01-01'), $this->day('2026-12-01'));
        self::assertEquals(new Attestation('ada', 'first-aid-card', $this->day('2025-01-01'), $this->day('2027-01-01')), $recorded);
        self::assertSame(['cpr', 'first-aid-card'], array_map(static fn (Attestation $attestation): string => $attestation->kind, $stage->attestations->attestationsOf('ada')));

        $stage->attestations->record('ada', 'first-aid-card', $this->day('2026-11-01'), $this->day('2029-11-01'));
        self::assertEquals([
            new Attestation('ada', 'cpr', $this->day('2025-01-01'), $this->day('2026-12-01')),
            new Attestation('ada', 'first-aid-card', $this->day('2026-11-01'), $this->day('2029-11-01')),
        ], $stage->attestations->attestationsOf('ada'));
        self::assertSame([], $stage->attestations->attestationsOf('bob'));

        self::assertTrue($stage->attestations->revoke('ada', 'cpr'));
        self::assertCount(1, $stage->attestations->attestationsOf('ada'));

        $stage->attestations->recordCheck('ada', $this->day('2026-01-01'), CheckResult::Cleared);
        $stage->attestations->record('bob', 'cpr', $this->day('2025-01-01'), $this->day('2026-12-01'));
        $stage->attestations->recordCheck('bob', $this->day('2026-01-01'), CheckResult::Cleared);
        $stage->attestations->forget('ada');
        self::assertSame([], $stage->attestations->attestationsOf('ada'));
        self::assertNull($stage->attestations->checkOf('ada'));
        self::assertCount(1, $stage->attestations->attestationsOf('bob'));
        self::assertNotNull($stage->attestations->checkOf('bob'));
    }

    public function testWithoutADispatcherTheNoticesAreStillRemembered(): void
    {
        $stage = self::stage();
        $attestations = new Attestations($stage->clearanceRepository, $stage->clock, $stage->attestations->requirements());
        $attestations->record('ada', 'first-aid-card', $this->day('2024-01-01'), $this->day('2026-12-20'));

        self::assertCount(1, $attestations->notify());
        self::assertSame([], $attestations->notify());
        self::assertSame([], $stage->events());
    }

    public function testANoticeGoesOutOnceForWhatExpiresWithinTheDaysOfNotice(): void
    {
        $stage = $this->stage();
        // Now is 2026-11-27 10:00 UTC; the notices reach 2026-12-27 10:00, the checks hold 36 months.
        $stage->attestations->record('ada', 'first-aid-card', $this->day('2024-01-01'), $this->day('2026-12-20'));
        $stage->attestations->record('ada', 'cpr', $this->day('2024-01-01'), $this->day('2026-12-27T10:00:01'));
        $stage->attestations->record('bob', 'first-aid-card', $this->day('2024-01-01'), $this->day('2027-02-01'));
        $stage->attestations->record('cy', 'first-aid-card', $this->day('2024-01-01'), $stage->clock->now());
        $stage->attestations->recordCheck('dee', $this->day('2023-12-10'), CheckResult::Cleared);
        $stage->attestations->recordCheck('eve', $this->day('2023-12-10'), CheckResult::NotCleared);
        $stage->attestations->recordCheck('fay', $this->day('2024-06-01'), CheckResult::Cleared);
        $stage->forget();

        $notices = $stage->attestations->notify();

        self::assertEquals([
            new ExpiryNotice('ada', 'first-aid-card', $this->day('2026-12-20')),
            new ExpiryNotice('dee', Requirements::BACKGROUND_CHECK, $this->day('2026-12-10')),
        ], $notices);
        self::assertSame($notices, $stage->events());
        self::assertSame([], $stage->attestations->notify());

        // A renewal is noticed again when it too expires soon.
        $stage->attestations->record('ada', 'first-aid-card', $this->day('2024-01-01'), $this->day('2026-12-21'));
        $stage->attestations->recordCheck('dee', $this->day('2023-12-11'), CheckResult::Cleared);
        self::assertEquals([
            new ExpiryNotice('ada', 'first-aid-card', $this->day('2026-12-21')),
            new ExpiryNotice('dee', Requirements::BACKGROUND_CHECK, $this->day('2026-12-11')),
        ], $stage->attestations->notify());

        $stage->clock->modify('+1 second');
        self::assertEquals([new ExpiryNotice('ada', 'cpr', $this->day('2026-12-27T10:00:01'))], $stage->attestations->notify());
    }

    public function testWhatExpiredIsPurged(): void
    {
        $stage = $this->stage();
        $now = $stage->clock->now();
        $stage->attestations->record('ada', 'first-aid-card', $this->day('2024-01-01'), $now);
        $stage->attestations->record('ada', 'cpr', $this->day('2024-01-01'), $now->modify('+1 second'));
        $stage->attestations->recordCheck('dee', new DateTimeImmutable('2023-11-27T10:00:00Z'), CheckResult::Cleared);
        $stage->attestations->recordCheck('eve', new DateTimeImmutable('2023-11-27T10:00:01Z'), CheckResult::NotCleared);

        self::assertSame(2, $stage->attestations->purge());
        self::assertSame(['cpr'], array_map(static fn (Attestation $attestation): string => $attestation->kind, $stage->attestations->attestationsOf('ada')));
        self::assertNull($stage->attestations->checkOf('dee'));
        self::assertNotNull($stage->attestations->checkOf('eve'));
        self::assertSame(0, $stage->attestations->purge());

        $stage->clock->modify('+1 second');
        self::assertSame(2, $stage->attestations->purge());
        self::assertSame([], $stage->attestations->attestationsOf('ada'));
        self::assertNull($stage->attestations->checkOf('eve'));
    }

    public function testTheCommandNoticesThenPurges(): void
    {
        $stage = $this->stage();
        $stage->attestations->record('ada', 'first-aid-card', $this->day('2024-01-01'), $this->day('2026-12-20'));
        $stage->attestations->record('bob', 'first-aid-card', $this->day('2024-01-01'), $stage->clock->now());

        $tester = new CommandTester(new AttestationsCommand($stage->attestations));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertMatchesRegularExpression('/(?<!\d)1 noticed, 1 purged\./', $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertMatchesRegularExpression('/(?<!\d)0 noticed, 0 purged\./', $tester->getDisplay());
        self::assertSame('phil:shifts:attestations', new AttestationsCommand($stage->attestations)->getName());
    }

    public function testTheStoreLimitsTheNoticesAndRefusesAResultItDoesNotKnow(): void
    {
        $stage = $this->stage();
        $repository = $stage->clearanceRepository;
        $after = $this->day('2026-01-01');
        $by = $this->day('2027-01-01');

        $stage->attestations->record('ada', 'first-aid-card', $this->day('2024-01-01'), $this->day('2026-07-01'));

        foreach (['ada', 'bob'] as $volunteer) {
            $stage->attestations->record($volunteer, 'cpr', $this->day('2024-01-01'), $this->day('2026-06-01'));
            $stage->attestations->recordCheck($volunteer, $this->day('2026-06-01'), CheckResult::Cleared);
        }

        self::assertSame(['ada'], array_map(static fn (Attestation $attestation): string => $attestation->volunteer, $repository->attestationsToNotice($after, $by, 1)));
        self::assertSame(['ada'], array_map(static fn (BackgroundCheck $check): string => $check->volunteer, $repository->checksToNotice($after, $by, 1)));
        $repository->markNoticed('ada', 'cpr', $by);
        $repository->markNoticed('bob', Requirements::BACKGROUND_CHECK, $by);
        $repository->markNoticed('nobody', 'cpr', $by);
        self::assertSame(['bob', 'ada'], array_map(static fn (Attestation $attestation): string => $attestation->volunteer, $repository->attestationsToNotice($after, $by, 3)));
        self::assertSame(['ada'], array_map(static fn (BackgroundCheck $check): string => $check->volunteer, $repository->checksToNotice($after, $by, 2)));

        $stage->connection->update(ShiftsTables::CHECKS, ['result' => 'maybe'], ['volunteer' => 'ada']);
        $this->expectExceptionObject(InvalidDocument::because('A stored column holds the result of a check.'));
        $repository->checkOf('ada');
    }

    private function stage(): Stage
    {
        return new Stage(requirements: new Requirements(['first-aid' => ['first-aid-card']], ['youth']));
    }

    private function day(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.(str_contains($day, 'T') ? 'Z' : 'T00:00:00Z'));
    }

    /**
     * @param Closure(): mixed $operation
     */
    private function assertRefused(string $reason, Closure $operation): void
    {
        try {
            $operation();
            self::fail('The operation was not refused.');
        } catch (ShiftRefused $shiftRefused) {
            self::assertSame($reason, $shiftRefused->reason);
        }
    }
}
