<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Unit\Sort;

use BackedEnum;
use Phil\Enums\Sort\SortDirections;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SortDirection;
use ValueError;

/**
 * @internal
 */
#[CoversClass(SortDirections::class)]
final class SortDirectionsTest extends TestCase
{
    #[Test]
    public function theNativeEnumIsThereBeforePhp86(): void
    {
        // On PHP 8.5, the floor of the package, only the polyfill declares it.
        self::assertTrue(enum_exists(SortDirection::class));
        self::assertFalse(is_subclass_of(SortDirection::class, BackedEnum::class));
        self::assertSame(['Ascending', 'Descending'], array_map(static fn (SortDirection $direction): string => $direction->name, SortDirection::cases()));
    }

    #[Test]
    public function aDirectionIsReadLeniently(): void
    {
        self::assertSame(
            [SortDirection::Ascending, SortDirection::Descending, SortDirection::Ascending, SortDirection::Descending, SortDirection::Ascending, SortDirection::Descending, SortDirection::Ascending, SortDirection::Descending],
            [SortDirections::parse('asc'), SortDirections::parse('desc'), SortDirections::parse('ascending'), SortDirections::parse('down'), SortDirections::parse('up'), SortDirections::parse('descending'), SortDirections::parse('Ascending'), SortDirections::parse('Descending')],
        );
        self::assertSame([SortDirection::Descending, SortDirection::Ascending, SortDirection::Descending], [SortDirections::parse('DESC', ignoreCase: true), SortDirections::parse('Up', ignoreCase: true), SortDirections::parse('DESCENDING', ignoreCase: true)]);
        self::assertNull(SortDirections::tryParse('DESC'));
        self::assertNull(SortDirections::tryParse('sideways', ignoreCase: true));

        $this->expectException(ValueError::class);
        $this->expectExceptionMessageIsOrContains('"DESC" is not a sort direction.');
        SortDirections::parse('DESC');
    }

    #[Test]
    public function aDirectionIsWrittenBackAsTheWordOfAnAddress(): void
    {
        self::assertSame(['asc', 'desc'], [SortDirections::toQuery(SortDirection::Ascending), SortDirections::toQuery(SortDirection::Descending)]);

        foreach (SortDirection::cases() as $direction) {
            self::assertSame($direction, SortDirections::parse(SortDirections::toQuery($direction)));
        }
    }

    #[Test]
    public function aDirectionTurnsAndCompares(): void
    {
        self::assertSame([SortDirection::Descending, SortDirection::Ascending], [SortDirections::descendingIf(true), SortDirections::descendingIf(false)]);
        self::assertSame([SortDirection::Descending, SortDirection::Ascending], [SortDirections::reverse(SortDirection::Ascending), SortDirections::reverse(SortDirection::Descending)]);
        self::assertSame(
            [-1, 1, 0, 1, -1, 0],
            [
                SortDirections::compare(SortDirection::Ascending, 1, 2),
                SortDirections::compare(SortDirection::Ascending, 'b', 'a'),
                SortDirections::compare(SortDirection::Ascending, 3, 3),
                SortDirections::compare(SortDirection::Descending, 1, 2),
                SortDirections::compare(SortDirection::Descending, 'b', 'a'),
                SortDirections::compare(SortDirection::Descending, 3, 3),
            ],
        );

        $values = [3, 1, 2];
        usort($values, SortDirections::comparator(SortDirection::Descending));
        self::assertSame([3, 2, 1], $values);
        usort($values, SortDirections::comparator(SortDirection::Ascending));
        self::assertSame([1, 2, 3], $values);
    }
}
