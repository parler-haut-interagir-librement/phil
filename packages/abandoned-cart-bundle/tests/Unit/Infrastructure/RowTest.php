<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use Phil\AbandonedCartBundle\Infrastructure\Doctrine\Row;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(Row::class)]
final class RowTest extends TestCase
{
    public function testAColumnThatIsNotTextIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('The column address is not text.');

        new Row(['address' => 42])->text('address');
    }

    public function testAMissingDateIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('The column ended_at is not a date.');

        new Row(['ended_at' => null])->dateOf('ended_at');
    }

    public function testAnAbsentOptionalColumnIsNull(): void
    {
        self::assertNull(new Row([])->optionalText('reopen_hash'));
        self::assertNull(new Row([])->optionalDate('reopen_until'));
        self::assertNull(Row::date(null));
    }
}
