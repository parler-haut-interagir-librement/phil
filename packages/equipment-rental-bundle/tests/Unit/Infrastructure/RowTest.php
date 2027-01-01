<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\ParameterType;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\Row;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\Writer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(Row::class)]
#[CoversClass(Writer::class)]
final class RowTest extends TestCase
{
    /**
     * @return iterable<string, array{Closure(Row): mixed, mixed, string}>
     */
    public static function unreadable(): iterable
    {
        $string = static fn (Row $row): string => $row->string('c');
        $integer = static fn (Row $row): int => $row->integer('c');
        $photos = static fn (Row $row): array => $row->evidence()->photos;

        yield 'no text' => [$string, null, 'c'];
        yield 'a number for a text' => [$string, 7, 'c'];
        yield 'no number' => [$integer, null, 'c'];
        yield 'a text for a number' => [$integer, '7 ', 'c'];
        yield 'a line break after a number' => [$integer, "7\n", 'c'];
        yield 'a letter before a number' => [$integer, 'a7', 'c'];
        yield 'a float' => [$integer, 7.5, 'c'];
        yield 'an amount without its currency' => [static fn (Row $row): mixed => $row->money('c', null), 7, 'currency'];
        yield 'photos that are not JSON' => [$photos, '[', 'photos'];
        yield 'photos that are a text' => [$photos, '"photo-1"', 'photos'];
        yield 'photos with names' => [$photos, '{"a": "photo-1"}', 'photos'];
        yield 'photos that are numbers' => [$photos, '[1]', 'photos'];
    }

    /**
     * @param Closure(Row): mixed $read
     */
    #[DataProvider('unreadable')]
    public function testWhatTheBundleDidNotWriteIsRefused(Closure $read, mixed $value, string $column): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The column "%s" of the rentals does not hold what the bundle writes.', $column));
        $read(new Row(['c' => $value, 'photos' => $value]));
    }

    public function testANumberIsReadFromATextToo(): void
    {
        self::assertSame([7, -7, null], [new Row(['c' => '7'])->integer('c'), new Row(['c' => '-7'])->number('c'), new Row([])->number('c')]);
    }

    public function testAMomentKeepsItsMicroseconds(): void
    {
        $moment = new DateTimeImmutable('2027-01-04 09:00:00.000250 UTC');

        self::assertSame($moment->getTimestamp() * 1_000_000 + 250, Row::microseconds($moment));
        self::assertEquals($moment, new Row(['c' => Row::microseconds($moment)])->moment('c'));
    }

    public function testEachValueIsBoundAsWhatItIs(): void
    {
        self::assertSame(['a' => ParameterType::NULL, 'b' => ParameterType::INTEGER, 'c' => ParameterType::STRING], Writer::types(['a' => null, 'b' => 7, 'c' => '7']));
    }
}
