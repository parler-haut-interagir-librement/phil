<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;
use Phil\QrAttendance\Room\RoomCodes;
use Phil\QrAttendance\Room\RoomKey;
use Phil\QrAttendance\Ticket\RevocationList;
use Phil\QrAttendance\Ticket\SignedTicketIssuer;
use Phil\QrAttendance\Ticket\SignedTicketResolver;
use Phil\QrAttendance\Ticket\SigningKey;
use Psr\Clock\ClockInterface;

/**
 * The paths a door and a room take: a ticket signed, a ticket read against a revocation list of 10 000 entries, and a
 * room code written and read.
 *
 * @Groups({"qr-attendance"})
 */
final readonly class QrAttendanceBench
{
    private SignedTicketIssuer $issuer;

    private SignedTicketResolver $resolver;

    private Credential $credential;

    private CredentialCode $code;

    private RoomCodes $rooms;

    private CheckpointId $room;

    private string $roomCode;

    public function __construct()
    {
        $key = SigningKey::generate('k1');
        $this->issuer = new SignedTicketIssuer($key);
        $this->resolver = new SignedTicketResolver([$key->verifyingKey()], new RevocationList(array_map(static fn (int $i): string => 'R-'.$i, range(1, 10_000))));
        $this->credential = Credential::of('R-20000', checkpoints: [CheckpointId::of('door')], validUntil: new DateTimeImmutable('2027-01-01T00:00:00Z'));
        $this->code = $this->issuer->issue($this->credential);
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('@3000015');
            }
        };
        $this->rooms = new RoomCodes([RoomKey::of('r1', str_repeat('s', 32))], $clock);
        $this->room = CheckpointId::of('session.42');
        $this->roomCode = $this->rooms->current($this->room)->value;
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchSignATicket(): void
    {
        $this->issuer->issue($this->credential);
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchReadATicket(): void
    {
        $this->resolver->resolve($this->code);
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchWriteARoomCode(): void
    {
        $this->rooms->current($this->room);
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchReadARoomCode(): void
    {
        $this->rooms->verify($this->roomCode);
    }
}
