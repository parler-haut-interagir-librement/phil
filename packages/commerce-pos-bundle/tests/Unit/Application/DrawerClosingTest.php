<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommercePosBundle\Application\CashSessions;
use Phil\CommercePosBundle\Application\SessionReport;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Register\RegisterRole;
use Phil\CommercePosBundle\Domain\ValueObject\DrawerCount;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The drawer's count at the close: blind, note by note, and a difference beyond the threshold approved by someone else.
 */
#[CoversClass(CashSessions::class)]
#[CoversClass(CashSession::class)]
#[CoversClass(SessionReport::class)]
#[CoversClass(PosRefused::class)]
final class DrawerClosingTest extends TestCase
{
    private Till $till;

    private DateTimeImmutable $at;

    #[Override]
    protected function setUp(): void
    {
        $this->till = new Till();
        $this->at = new DateTimeImmutable('2026-11-03 18:00:00');
    }

    public function testABlindDrawerHidesWhatItShouldHoldUntilItIsCounted(): void
    {
        $sessions = $this->sessions(blind: true);
        $session = $sessions->open('front', 'ada', $this->cad(10_000), $this->at);

        try {
            $sessions->report($session->id);
            self::fail('The report of a drawer counted blind was given before the count.');
        } catch (PosRefused $posRefused) {
            self::assertSame(\sprintf('The drawer of the session %s is counted blind: what it should hold is shown once it is closed.', $session->id), $posRefused->getMessage());
        }

        self::assertSame(10_000, $sessions->report($session->id, reveal: true)->expected()->minorUnits);

        $report = $sessions->close($session->id, $this->cad(9_950), 'ada', $this->at);

        self::assertSame([10_000, 9_950, -50], [$report->expected()->minorUnits, $report->counted()?->minorUnits, $report->overShort()?->minorUnits]);
        self::assertSame(-50, $sessions->report($session->id)->overShort()?->minorUnits);
    }

    public function testADrawerNotCountedBlindIsReportedSoFar(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(10_000), $this->at);

        self::assertSame(10_000, $this->till->sessions->report($session->id)->expected()->minorUnits);
    }

    public function testADrawerIsCountedNoteByNote(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(10_000), $this->at);
        $count = DrawerCount::of(Currency::of('CAD'), [5_000 => 1, 2_000 => 2, 25 => 4]);

        $report = $this->till->sessions->close($session->id, $count, 'ada', $this->at);

        self::assertSame([9_100, -900], [$report->counted()?->minorUnits, $report->overShort()?->minorUnits]);
        self::assertSame([5_000 => 1, 2_000 => 2, 25 => 4], $session->countDetail()?->pieces);
        self::assertSame('CAD', $session->countDetail()->currency->code);
    }

    public function testADrawerCountedAsOneAmountKeepsNoDetail(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
        $this->till->sessions->close($session->id, $this->cad(0), 'ada', $this->at);

        self::assertNull($session->countDetail());
    }

    public function testADrawerCountedInAnotherCurrencyIsRefused(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The cash counted in the session %s is zero or more, in CAD.', $session->id));

        $this->till->sessions->close($session->id, DrawerCount::of(Currency::of('USD'), [100 => 1]), 'ada', $this->at);
    }

    public function testEachRegisterOfAFairIsClosedFromOne(): void
    {
        $this->till->registers->create('booth', 'Booth', Currency::of('CAD'), 5, 'fair', role: RegisterRole::Mobile);
        $front = $this->till->sessions->open('front', 'ada', $this->cad(1_000), $this->at);
        $booth = $this->till->sessions->open('booth', 'bob', $this->cad(2_000), $this->at);

        // One person counts both drawers, at the register they stand at.
        foreach (['front' => 1_000, 'booth' => 2_000] as $register => $counted) {
            $this->till->sessions->close($this->till->sessions->current($register)->id, $this->cad($counted), 'ada', $this->at);
        }

        self::assertSame([false, false, 'ada', 'ada'], [$front->isOpen(), $booth->isOpen(), $front->closedBy(), $booth->closedBy()]);
    }

    public function testADifferenceBeyondTheThresholdWaitsForAnApproval(): void
    {
        $sessions = $this->sessions(threshold: 500);
        $within = $sessions->open('front', 'ada', $this->cad(10_000), $this->at);
        $sessions->close($within->id, $this->cad(9_500), 'ada', $this->at);
        $beyond = $sessions->open('front', 'ada', $this->cad(10_000), $this->at);
        $sessions->close($beyond->id, $this->cad(10_501), 'ada', $this->at->modify('+1 minute'));

        self::assertFalse($within->awaitsApproval());
        self::assertTrue($beyond->awaitsApproval());
        self::assertSame([$beyond], $sessions->awaitingApproval($this->at, $this->at->modify('+1 hour')));
        self::assertSame([], $sessions->awaitingApproval($this->at, $this->at->modify('+1 hour'), 'booth'));

        $sessions->approve($beyond->id, 'bob', $this->at->modify('+2 minutes'));

        self::assertSame(['bob', '2026-11-03 18:02:00'], [$beyond->approvedBy(), $beyond->approvedAt()?->format('Y-m-d H:i:s')]);
        self::assertSame([], $sessions->awaitingApproval($this->at, $this->at->modify('+1 hour')));
    }

    public function testWithoutAThresholdNoCloseWaits(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(10_000), $this->at);
        $this->till->sessions->close($session->id, $this->cad(0), 'ada', $this->at);

        self::assertFalse($session->awaitsApproval());
        self::assertSame([], $this->till->sessions->awaitingApproval($this->at, $this->at->modify('+1 hour')));
    }

    public function testAThresholdOfZeroAsksForAnyDifferenceToBeApproved(): void
    {
        $sessions = $this->sessions(threshold: 0);
        $exact = $sessions->open('front', 'ada', $this->cad(100), $this->at);
        $sessions->close($exact->id, $this->cad(100), 'ada', $this->at);
        $short = $sessions->open('front', 'ada', $this->cad(100), $this->at);
        $sessions->close($short->id, $this->cad(99), 'ada', $this->at);

        self::assertSame([false, true], [$exact->awaitsApproval(), $short->awaitsApproval()]);
    }

    public function testOnlyAnotherPersonApprovesADifferenceThatWaits(): void
    {
        $sessions = $this->sessions(threshold: 0);
        $session = $sessions->open('front', 'ada', $this->cad(100), $this->at);
        $this->till->registers->create('booth', 'Booth', Currency::of('CAD'));
        $exact = $sessions->open('booth', 'ada', $this->cad(100), $this->at);
        $sessions->close($exact->id, $this->cad(100), 'ada', $this->at);

        foreach ([
            [$session->id, 'bob', \sprintf('The session %s has no cash difference waiting for an approval.', $session->id)],
            [$exact->id, 'bob', \sprintf('The session %s has no cash difference waiting for an approval.', $exact->id)],
        ] as [$id, $by, $message]) {
            try {
                $sessions->approve($id, $by, $this->at);
                self::fail('A difference nobody waits on was approved.');
            } catch (PosRefused $refused) {
                self::assertSame($message, $refused->getMessage());
            }
        }

        $sessions->close($session->id, $this->cad(0), 'ada', $this->at);

        try {
            $sessions->approve($session->id, 'ada', $this->at);
            self::fail('The person who closed the session approved its difference.');
        } catch (PosRefused $posRefused) {
            self::assertSame(\sprintf('The cash difference of the session %s is approved by someone other than the person who closed it.', $session->id), $posRefused->getMessage());
        }

        try {
            $sessions->approve($session->id, ' ', $this->at);
            self::fail('Nobody approved the difference.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame('A person at the register is named in 1 to 255 characters.', $invalidValue->getMessage());
        }

        $sessions->approve($session->id, 'bob', $this->at);

        $this->expectException(PosRefused::class);
        $this->expectExceptionMessageIsOrContains('has no cash difference waiting for an approval.');

        $sessions->approve($session->id, 'cleo', $this->at);
    }

    public function testAThresholdIsZeroOrMore(): void
    {
        self::assertInstanceOf(CashSessions::class, $this->sessions(threshold: 0));

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A cash-difference approval threshold is zero or more.');

        $this->sessions(threshold: -1);
    }

    private function sessions(bool $blind = false, ?int $threshold = null): CashSessions
    {
        return new CashSessions($this->till->registers, $this->till->pos, $this->till->pos, $blind, $threshold);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
