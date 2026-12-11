<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Internal\Rules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rules::class)]
#[CoversClass(InvalidMenu::class)]
final class RulesTest extends TestCase
{
    public function testAnIdIsKept(): void
    {
        self::assertSame('a', Rules::id('a', 'an item'));
        self::assertSame('0_a-b', Rules::id('0_a-b', 'an item'));
        self::assertSame(str_repeat('a', 64), Rules::id(str_repeat('a', 64), 'an item'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badIds(): iterable
    {
        yield 'empty' => [''];
        yield 'leading dash' => ['-a'];
        yield 'leading underscore' => ['_a'];
        yield 'upper case' => ['Latte'];
        yield 'space' => ['a b'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'trailing line break' => ["a\n"];
        yield 'leading line break' => ["\na"];
    }

    #[DataProvider('badIds')]
    public function testABadIdIsRefused(string $id): void
    {
        $this->expectException(InvalidMenu::class);
        $this->expectExceptionMessageIs(\sprintf('The menu is invalid: the id of an item, "%s", is not 1 to 64 lower-case letters, digits, "-" or "_".', $id));

        Rules::id($id, 'an item');
    }

    public function testATextIsOneTrimmedLine(): void
    {
        self::assertSame('Oat or cow milk', Rules::text("  Oat\n\tor\u{A0}cow  milk \r\n", 'it', 100));
    }

    public function testCharactersBeyondLatin1AreNotControlCharacters(): void
    {
        self::assertSame('5 € — ½', Rules::text('5 € — ½', 'it', 10));
    }

    public function testATextAtItsMaximumIsKept(): void
    {
        self::assertSame(str_repeat('é', 5), Rules::text(str_repeat('é', 5), 'it', 5));
    }

    public function testATextOverItsMaximumIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the name is longer than 5 characters'));

        Rules::text(str_repeat('é', 6), 'the name', 5);
    }

    public function testAnEmptyTextIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the name is empty'));

        Rules::text(" \n ", 'the name', 5);
    }

    public function testAnOptionalTextMayBeEmpty(): void
    {
        self::assertSame('', Rules::text(' ', 'it', 5, true));
    }

    public function testATextThatIsNotUtf8IsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the name is not UTF-8'));

        Rules::text("caf\xE9", 'the name', 5);
    }

    public function testATextWithAControlCharacterIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the name holds a control character'));

        Rules::text("a\u{7}b", 'the name', 5);
    }

    public function testAPriceMayBeZero(): void
    {
        $free = Money::zero(Currency::of('CAD'));

        self::assertSame($free, Rules::price($free, 'it'));
    }

    public function testANegativePriceIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the price of the item "a" is negative'));

        Rules::price(Money::of(-1, Currency::of('CAD')), 'the item "a"');
    }
}
