<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use Phil\ExpenseSplit\Exception\ExpenseSplitException;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Exception\UnknownEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidGroup::class)]
#[CoversClass(UnknownEntry::class)]
final class ExceptionsTest extends TestCase
{
    public function testAnInvalidGroupNamesItsPlace(): void
    {
        $at = InvalidGroup::at('expenses[1].paidOn', 'not a string');

        self::assertSame(['expenses[1].paidOn', 'not a string'], [$at->path, $at->reason]);
        self::assertSame('The group is invalid at expenses[1].paidOn: not a string.', $at->getMessage());
        self::assertSame('The group is invalid: the name of a group is empty.', InvalidGroup::because('the name of a group is empty')->getMessage());
        self::assertSame('', InvalidGroup::because('x')->path);
        self::assertInstanceOf(ExpenseSplitException::class, $at);
    }

    public function testAnUnknownEntrySaysWhichKindAndId(): void
    {
        $member = UnknownEntry::member('ana');

        self::assertSame(['member', 'ana'], [$member->kind, $member->id]);
        self::assertSame('The group has no member "ana".', $member->getMessage());
        self::assertSame('The group has no expense "e1".', UnknownEntry::expense('e1')->getMessage());
        self::assertSame('The group has no settlement "s1".', UnknownEntry::settlement('s1')->getMessage());
        self::assertInstanceOf(ExpenseSplitException::class, $member);
    }
}
