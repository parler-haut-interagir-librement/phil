<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Record;

use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpiryRecord::class)]
final class ExpiryRecordTest extends TestCase
{
    public function testTheFailuresOfAReminderAreCountedFromItsReview(): void
    {
        $record = new ExpiryRecord(World::page());
        $failed = $record->reminderFailed($record);

        self::assertSame(3, new ExpiryRecord(World::page(), revision: 3)->reminderFailed($record)->revision, 'the one just saved, or the next save is refused');
        self::assertSame([0, 1, 0], [$record->reminderFailures, $failed->reminderFailures, $failed->dueForReview(null, null)->reminderFailures]);
    }

    public function testARestoredContentLosesAnEmbargoThatJustEndedAndItsLastExpiry(): void
    {
        $now = World::at('2027-03-01');
        $restored = new ExpiryRecord(World::page(), visibleFrom: $now, expiresAt: World::at('2027-04-01'), removedExpiresAt: World::at('2027-02-01'))->restored($now);

        self::assertNull($restored->visibleFrom);
        self::assertNull($restored->expiresAt);
        self::assertEquals(World::at('2027-04-01'), $restored->removedExpiresAt);
    }
}
