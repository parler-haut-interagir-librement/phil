<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit\Room;

use DateTimeImmutable;
use Phil\Checkin\AdmissionPolicy;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;
use Phil\Checkin\DeviceId;
use Phil\Checkin\InMemoryCheckInLedger;
use Phil\Checkin\ScanId;
use Phil\Checkin\ScanOutcome;
use Phil\QrAttendance\Room\OneCredential;
use Phil\QrAttendance\Room\RoomAttendance;
use Phil\QrAttendance\Room\RoomCodes;
use Phil\QrAttendance\Room\RoomCodeStatus;
use Phil\QrAttendance\Room\RoomKey;
use Phil\QrAttendance\Room\RoomScan;
use Phil\QrAttendance\Tests\Unit\Fixture\FrozenClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoomAttendance::class)]
#[CoversClass(RoomScan::class)]
#[CoversClass(OneCredential::class)]
final class RoomAttendanceTest extends TestCase
{
    private FrozenClock $clock;

    private RoomCodes $codes;

    private InMemoryCheckInLedger $ledger;

    private RoomAttendance $attendance;

    private CheckpointId $room;

    private DeviceId $phone;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock();
        $this->clock->at(3_000_015);

        $this->codes = new RoomCodes([RoomKey::of('r1', str_repeat('s', 32))], $this->clock);
        $this->ledger = new InMemoryCheckInLedger();
        $this->attendance = new RoomAttendance($this->codes, $this->ledger, $this->clock);
        $this->room = CheckpointId::of('session.42');
        $this->phone = DeviceId::of('member-7');
    }

    public function testRecordsTheAttendeeAtTheCheckpointOfTheCode(): void
    {
        $credential = Credential::of('session.42:member-7', checkpoints: [$this->room]);

        $scan = $this->attendance->attend($this->codes->current($this->room)->value, $credential, $this->phone);

        self::assertSame(RoomCodeStatus::Valid, $scan->status);
        self::assertEquals($this->room, $scan->checkpoint);
        self::assertTrue($scan->isAdmitted());
        self::assertSame(ScanOutcome::Admitted, $scan->result?->outcome);
        self::assertSame($credential, $scan->result->credential);
        self::assertSame('session.42', $scan->result->checkIn?->checkpoint->value);
        self::assertSame('member-7', $scan->result->checkIn->device->value);
        self::assertSame(1, $this->ledger->attendance('session.42:member-7')->entries);
    }

    public function testASecondScanIsNotASecondPresence(): void
    {
        $credential = Credential::of('session.42:member-7');
        $code = $this->codes->current($this->room)->value;

        $this->attendance->attend($code, $credential, $this->phone);
        $again = $this->attendance->attend($code, $credential, $this->phone);

        self::assertFalse($again->isAdmitted());
        self::assertSame(ScanOutcome::AlreadyAdmitted, $again->result?->outcome);
        self::assertSame(1, $this->ledger->attendance('session.42:member-7')->entries);
    }

    public function testTheSameScanSentAgainIsReplayed(): void
    {
        $credential = Credential::of('session.42:member-7');
        $code = $this->codes->current($this->room)->value;
        $id = ScanId::generate();

        $this->attendance->attend($code, $credential, $this->phone, $id);
        $again = $this->attendance->attend($code, $credential, $this->phone, $id);

        self::assertTrue($again->isAdmitted());
        self::assertTrue($again->result?->replayed);
        self::assertSame($id->value, $again->result->checkIn?->id->value);
    }

    public function testAnExpiredCodeRecordsNothing(): void
    {
        $code = $this->codes->current($this->room)->value;
        $this->clock->at(3_000_060);

        $scan = $this->attendance->attend($code, Credential::of('session.42:member-7'), $this->phone);

        self::assertSame(RoomCodeStatus::Expired, $scan->status);
        self::assertNull($scan->checkpoint);
        self::assertNull($scan->result);
        self::assertFalse($scan->isAdmitted());
        self::assertSame(0, $this->ledger->attendance('session.42:member-7')->entries);
    }

    public function testAnInvalidCodeRecordsNothing(): void
    {
        $scan = $this->attendance->attend('R1~r1~session.42~100000~AAAAAAAAAAAAAAAAAAAAAA', Credential::of('session.42:member-7'), $this->phone);

        self::assertSame(RoomCodeStatus::Invalid, $scan->status);
        self::assertNull($scan->result);
        self::assertSame(0, $this->ledger->attendance('session.42:member-7')->entries);
    }

    public function testTheCredentialMustOpenTheRoom(): void
    {
        $scan = $this->attendance->attend($this->codes->current($this->room)->value, Credential::of('session.43:member-7', checkpoints: [CheckpointId::of('session.43')]), $this->phone);

        self::assertSame(RoomCodeStatus::Valid, $scan->status);
        self::assertSame(ScanOutcome::WrongCheckpoint, $scan->result?->outcome);
        self::assertFalse($scan->isAdmitted());
    }

    public function testThePolicyLetsAnAttendeeInEarly(): void
    {
        $credential = Credential::of('session.42:member-7', validFrom: new DateTimeImmutable('@3000615'));
        $code = $this->codes->current($this->room)->value;

        self::assertSame(ScanOutcome::NotYetValid, $this->attendance->attend($code, $credential, $this->phone)->result?->outcome);
        self::assertTrue(new RoomAttendance($this->codes, $this->ledger, $this->clock, new AdmissionPolicy(600))->attend($code, $credential, $this->phone)->isAdmitted());
    }

    public function testTheOneCredentialIsGivenForAnyCode(): void
    {
        $credential = Credential::of('A');

        self::assertSame($credential, new OneCredential($credential)->resolve(CredentialCode::of('anything')));
    }
}
