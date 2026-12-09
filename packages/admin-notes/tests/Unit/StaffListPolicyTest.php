<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit;

use Phil\AdminNotes\Exception\InvalidNote;
use Phil\AdminNotes\RecordRef;
use Phil\AdminNotes\StaffListPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StaffListPolicy::class)]
final class StaffListPolicyTest extends TestCase
{
    public function testStaffReadAndWriteAndManagersAlsoManage(): void
    {
        $policy = new StaffListPolicy(['ada', 'bob'], ['boss']);
        $record = new RecordRef('member', '7');

        foreach (['ada', 'bob', 'boss'] as $member) {
            self::assertTrue($policy->mayRead($member, $record), $member);
            self::assertTrue($policy->mayWrite($member, $record), $member);
        }

        self::assertFalse($policy->mayManage('ada', $record));
        self::assertTrue($policy->mayManage('boss', $record));

        self::assertFalse($policy->mayRead('carol', $record));
        self::assertFalse($policy->mayWrite('carol', $record));
        self::assertFalse($policy->mayManage('carol', $record));
    }

    public function testWithoutManagersNobodyManages(): void
    {
        $policy = new StaffListPolicy(['ada']);

        self::assertFalse($policy->mayManage('ada', new RecordRef('member', '7')));
    }

    public function testTheStaffAreChecked(): void
    {
        $this->expectException(InvalidNote::class);
        new StaffListPolicy(['ada@example.org']);
    }

    public function testTheManagersAreChecked(): void
    {
        $this->expectException(InvalidNote::class);
        new StaffListPolicy([], ['']);
    }
}
