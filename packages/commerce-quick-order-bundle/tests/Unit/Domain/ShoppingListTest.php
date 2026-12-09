<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingListLine;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShoppingList::class)]
#[CoversClass(ShoppingListLine::class)]
final class ShoppingListTest extends TestCase
{
    private DateTimeImmutable $at;

    private SellableReference $dice;

    private SellableReference $cards;

    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $this->dice = SellableReference::of('product', 'dice');
        $this->cards = SellableReference::of('product', 'cards');
    }

    public function testANewListIsEmptyAndNotYetStored(): void
    {
        $list = ShoppingList::create('account-1', 'December', $this->at);

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $list->id);
        self::assertNotSame($list->id, ShoppingList::create('account-1', 'December', $this->at)->id);
        self::assertSame('account-1', $list->owner);
        self::assertSame('December', $list->name());
        self::assertSame([], $list->lines());
        self::assertSame($this->at, $list->createdAt);
        self::assertSame($this->at, $list->changedAt());
        self::assertSame(0, $list->version());
    }

    public function testAnEmailAddressIsNoOwner(): void
    {
        $this->expectException(InvalidValue::class);

        ShoppingList::create('ann@example.org', 'December', $this->at);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('é', 256)];
        yield 'on two lines' => ["Dec\nember"];
        yield 'ending with a line feed' => ["December\n"];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedNames')]
    public function testANameIsOneLineOfOneTo255Characters(string $name): void
    {
        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs('A shopping list has a name: 1 to 255 characters on one line.');

        ShoppingList::create('account-1', $name, $this->at);
    }

    public function testTheLongestNameIsKept(): void
    {
        self::assertSame(str_repeat('é', 255), ShoppingList::create('account-1', str_repeat('é', 255), $this->at)->name());
    }

    public function testLinesAreSetAddedAndRemovedInTheOrderFirstAdded(): void
    {
        $list = ShoppingList::create('account-1', 'December', $this->at);
        $later = $this->at->modify('+1 hour');
        $list->set($this->dice, 2, $this->at);
        $list->add($this->cards, 3, $this->at);
        $list->add($this->dice, 4, $later);

        self::assertEquals([new ShoppingListLine($this->dice, 6), new ShoppingListLine($this->cards, 3)], $list->lines());
        self::assertTrue($list->has($this->dice));
        self::assertSame(6, $list->quantityOf($this->dice));
        self::assertSame($later, $list->changedAt());

        $list->set($this->dice, 1, $this->at);
        self::assertSame(1, $list->quantityOf($this->dice));

        $list->remove($this->dice, $later->modify('+1 hour'));
        self::assertFalse($list->has($this->dice));
        self::assertSame(0, $list->quantityOf($this->dice));
        self::assertEquals($later->modify('+1 hour'), $list->changedAt());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedQuantities(): iterable
    {
        yield 'zero' => [0];
        yield 'past the most' => [10_000];
    }

    #[DataProvider('refusedQuantities')]
    public function testASetQuantityIsOneToTheMost(int $quantity): void
    {
        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs('A shopping list holds 1 to 9999 units of product:dice.');

        ShoppingList::create('account-1', 'December', $this->at)->set($this->dice, $quantity, $this->at);
    }

    public function testAnAddedQuantityIsOneOrMore(): void
    {
        $list = ShoppingList::create('account-1', 'December', $this->at);
        $list->set($this->dice, 2, $this->at);

        try {
            $list->add($this->dice, 0, $this->at);
            self::fail('Adding no unit is refused.');
        } catch (QuickOrderRefused $quickOrderRefused) {
            self::assertSame('A shopping list holds 1 to 9999 units of product:dice.', $quickOrderRefused->getMessage());
        }

        $list->add($this->dice, 9_997, $this->at);
        self::assertSame(9_999, $list->quantityOf($this->dice));

        $this->expectException(QuickOrderRefused::class);

        $list->add($this->dice, 1, $this->at);
    }

    public function testALineWithOptionValuesIsRefused(): void
    {
        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs('A shopping list holds sellables without option values; product.0123456789abcdef:dice carries some.');

        ShoppingList::create('account-1', 'December', $this->at)->set(SellableReference::of('product', 'dice', '0123456789abcdef'), 1, $this->at);
    }

    public function testAFullListTakesNoNewLineButChangesItsOwn(): void
    {
        $list = ShoppingList::create('account-1', 'December', $this->at);

        for ($index = 1; $index < ShoppingList::MAX_LINES; ++$index) {
            $list->set(SellableReference::of('product', 'p'.$index), 1, $this->at);
        }

        self::assertFalse($list->isFull());
        $list->set($this->dice, 1, $this->at);
        self::assertTrue($list->isFull());
        $list->set($this->dice, 2, $this->at);
        self::assertSame(2, $list->quantityOf($this->dice));

        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs('A shopping list holds at most 500 lines.');

        $list->set($this->cards, 1, $this->at);
    }

    public function testARenameMovesTheChangeDate(): void
    {
        $list = ShoppingList::create('account-1', 'December', $this->at);
        $list->rename('January', $this->at->modify('+1 day'));

        self::assertSame('January', $list->name());
        self::assertEquals($this->at->modify('+1 day'), $list->changedAt());
    }

    public function testADuplicateIsANewListOfTheSameOwnerAndLines(): void
    {
        $list = ShoppingList::create('account-1', 'December', $this->at);
        $list->set($this->dice, 2, $this->at);
        $list->storedAs(3);

        $copy = $list->duplicate('December again', $this->at->modify('+1 day'));

        self::assertNotSame($list->id, $copy->id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $copy->id);
        self::assertSame('account-1', $copy->owner);
        self::assertSame('December again', $copy->name());
        self::assertEquals($list->lines(), $copy->lines());
        self::assertEquals($this->at->modify('+1 day'), $copy->createdAt);
        self::assertEquals($this->at->modify('+1 day'), $copy->changedAt());
        self::assertSame(0, $copy->version());
        self::assertSame(3, $list->version());
    }

    public function testADuplicateKeepsTheRulesOfAName(): void
    {
        $this->expectException(QuickOrderRefused::class);

        ShoppingList::create('account-1', 'December', $this->at)->duplicate('', $this->at);
    }

    public function testAStoredListIsRebuiltAsItWasWritten(): void
    {
        $changed = $this->at->modify('+1 day');
        $list = ShoppingList::stored(str_repeat('a', 32), 'account-1', 'December', ['product:dice' => 2, 'product:cards' => 1], $this->at, $changed, 4);

        self::assertSame(str_repeat('a', 32), $list->id);
        self::assertSame('account-1', $list->owner);
        self::assertSame('December', $list->name());
        self::assertEquals([new ShoppingListLine($this->dice, 2), new ShoppingListLine($this->cards, 1)], $list->lines());
        self::assertSame($this->at, $list->createdAt);
        self::assertSame($changed, $list->changedAt());
        self::assertSame(4, $list->version());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'too short' => [str_repeat('a', 31)];
        yield 'too long' => [str_repeat('a', 33)];
        yield 'in capitals' => [str_repeat('A', 32)];
        yield 'with a line feed' => [str_repeat('a', 32)."\n"];
    }

    #[DataProvider('refusedIdentifiers')]
    public function testAStoredIdentifierIsThirtyTwoHexadecimalDigits(string $id): void
    {
        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs(\sprintf('"%s" is not the identifier of a shopping list.', $id));

        ShoppingList::stored($id, 'account-1', 'December', [], $this->at, $this->at, 1);
    }

    public function testAStoredListKeepsTheRulesOfItsLines(): void
    {
        $this->expectException(QuickOrderRefused::class);

        ShoppingList::stored(str_repeat('a', 32), 'account-1', 'December', ['product:dice' => 0], $this->at, $this->at, 1);
    }
}
