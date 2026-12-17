<?php

declare(strict_types=1);

namespace Phil\StructuredData\Tests\Unit;

use Phil\StructuredData\ApprovedRevision;
use Phil\StructuredData\Contract\Approvable;
use Phil\StructuredData\Contract\Revisioned;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ApprovedRevision::class)]
final class ApprovedRevisionTest extends TestCase
{
    public function testARevisionedRecordGivesItsApprovedRevisionNeverItsDraft(): void
    {
        $approved = $this->revision('2027-04-10', true);
        $record = $this->record($approved, $this->revision('2027-05-01', false));

        self::assertSame($approved, ApprovedRevision::of($record));
    }

    public function testARecordWithoutAnApprovedRevisionHasNone(): void
    {
        self::assertNull(ApprovedRevision::of($this->record(null, $this->revision('2027-05-01', false))));
    }

    public function testADraftHandedOverAsApprovedIsRefused(): void
    {
        self::assertNull(ApprovedRevision::of($this->record($this->revision('2027-05-01', false), null)));
    }

    public function testAnApprovableRecordIsItsOwnRevisionOnceApproved(): void
    {
        $approved = $this->revision('2027-04-10', true);

        self::assertSame($approved, ApprovedRevision::of($approved));
        self::assertNull(ApprovedRevision::of($this->revision('2027-04-10', false)));
    }

    public function testAnyOtherRecordIsTakenAsItIs(): void
    {
        $record = new stdClass();
        $revision = new stdClass();

        self::assertSame($record, ApprovedRevision::of($record));
        self::assertSame($revision, ApprovedRevision::of($this->record($revision, null)));
    }

    private function revision(string $startDate, bool $approved): Approvable
    {
        return new readonly class($startDate, $approved) implements Approvable {
            public function __construct(public string $startDate, private bool $approved)
            {
            }

            public function isApproved(): bool
            {
                return $this->approved;
            }
        };
    }

    private function record(?object $approved, ?object $draft): Revisioned
    {
        return new readonly class($approved, $draft) implements Revisioned {
            public function __construct(private ?object $approved, public ?object $draft)
            {
            }

            public function approvedRevision(): ?object
            {
                return $this->approved;
            }
        };
    }
}
