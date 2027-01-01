<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit\Infrastructure\Money;

use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Infrastructure\Money\LibraryGenrePrices;
use Phil\DirectoryBundle\Infrastructure\Money\PriceLine;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PriceLine::class)]
#[CoversClass(LibraryGenrePrices::class)]
final class PriceLineTest extends TestCase
{
    public function testAPriceKeepsItsExactAmountAndItsCurrency(): void
    {
        $prices = new LibraryGenrePrices();
        $stored = $prices->stored([
            4 => ['label' => ' Adulte ', 'amount' => '25.5', 'currency' => 'CAD', 'note' => ' Taxes comprises '],
            9 => ['label' => 'Membre', 'free' => false, 'amount' => '1500', 'currency' => 'JPY', 'note' => ' '],
            12 => ['label' => str_repeat('é', 255), 'free' => true, 'currency' => 'CAD'],
        ]);

        self::assertSame([
            ['label' => 'Adulte', 'free' => false, 'amount' => '25.50', 'currency' => 'CAD', 'note' => 'Taxes comprises'],
            ['label' => 'Membre', 'free' => false, 'amount' => '1500', 'currency' => 'JPY', 'note' => null],
            ['label' => str_repeat('é', 255), 'free' => true, 'amount' => null, 'currency' => null, 'note' => null],
        ], $stored);
        self::assertSame($stored, $prices->stored($stored));
        self::assertEquals([PriceLine::of('Adulte', Money::of(2550, Currency::of('CAD')), 'Taxes comprises'), PriceLine::free('Enfant', 'Moins de 12 ans')], $prices->read([$stored[0], ['label' => 'Enfant', 'free' => true, 'note' => 'Moins de 12 ans']]));
        self::assertCount(50, $prices->read(array_fill(0, 50, $stored[0])));
    }

    /**
     * @param array<array-key, mixed> $prices
     */
    #[DataProvider('refused')]
    public function testAPriceIsRefused(string $message, array $prices): void
    {
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains($message);
        new LibraryGenrePrices()->stored($prices);
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>}>
     */
    public static function refused(): iterable
    {
        $price = ['label' => 'Adulte', 'amount' => '25', 'currency' => 'CAD'];

        yield 'not an array' => ['A price is a label, an amount with its currency or "free", and maybe a note.', ['25']];
        yield 'a number' => ['The "amount" of a price is a text.', [['amount' => 25] + $price]];
        yield 'neither an amount nor free' => ['A price has an amount and its currency, or is free.', [['label' => 'Adulte', 'currency' => 'CAD']]];
        yield 'no currency' => ['A price has an amount and its currency, or is free.', [['label' => 'Adulte', 'amount' => '25']]];
        yield 'an amount and free' => ['A price that is free has no amount.', [['free' => true] + $price]];
        // Zero stands for a price nobody knows in many tables: whoever imports says which it is.
        yield 'zero' => ['The amount of a price is more than zero; what costs nothing is said free.', [['amount' => '0.00'] + $price]];
        yield 'less than zero' => ['The amount of a price is more than zero', [['amount' => '-5'] + $price]];
        yield 'finer than a cent' => ['25.555', [['amount' => '25.555'] + $price]];
        yield 'an unknown currency' => ['ZZZ', [['currency' => 'ZZZ'] + $price]];
        yield 'no label' => ['The label of a price must be trimmed and not empty', [['free' => true]]];
        yield 'a long label' => ['The label of a price is longer than 255 characters.', [['label' => str_repeat('é', 256)] + $price]];
        yield 'a note of two lines' => ['The note of a price is a single line.', [['note' => "a\nb"] + $price]];
        yield 'too many' => ['A listing has 50 prices at most.', array_fill(0, 51, $price)];
    }
}
