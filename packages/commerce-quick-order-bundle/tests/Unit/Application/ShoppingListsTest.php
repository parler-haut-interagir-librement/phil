<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Application;

use Closure;
use Phil\CommerceBundle\Domain\ValueObject\LineConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\OptionChoice;
use Phil\CommerceBundle\Domain\ValueObject\OptionDefinition;
use Phil\CommerceBundle\Domain\ValueObject\OptionSet;
use Phil\CommerceBundle\Domain\ValueObject\OptionValue;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\ShoppingLists;
use Phil\CommerceQuickOrderBundle\Domain\CopiedLine;
use Phil\CommerceQuickOrderBundle\Domain\CopyOutcome;
use Phil\CommerceQuickOrderBundle\Domain\CreatedList;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingListLine;
use Phil\CommerceQuickOrderBundle\Infrastructure\Memory\InMemoryShoppingLists;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Catalogue;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShoppingLists::class)]
#[CoversClass(CreatedList::class)]
#[CoversClass(CopiedLine::class)]
final class ShoppingListsTest extends TestCase
{
    private Shop $shop;

    private InMemoryShoppingLists $store;

    private ShoppingLists $lists;

    protected function setUp(): void
    {
        $this->shop = new Shop();
        $this->store = new InMemoryShoppingLists();
        $this->lists = new ShoppingLists($this->store, [$this->shop->catalogue], admission: $this->shop->door);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedMaxima(): iterable
    {
        yield 'none' => [0];
        yield 'past a thousand' => [1_001];
    }

    #[DataProvider('refusedMaxima')]
    public function testTheMostListsIsBounded(int $max): void
    {
        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs(\sprintf('An owner keeps 1 to 1 000 shopping lists; %d is not.', $max));

        new ShoppingLists($this->store, [], $max);
    }

    public function testTheBoundsOfTheMostListsAreAllowed(): void
    {
        new ShoppingLists($this->store, [], 1);
        new ShoppingLists($this->store, [], 1_000);
        $this->expectNotToPerformAssertions();
    }

    public function testAListIsCreatedAndFoundByItsOwner(): void
    {
        $list = $this->lists->create('account-1', 'December', Shop::at());

        self::assertSame($list->id, $this->lists->find($list->id, 'account-1')->id);
        self::assertSame(1, $list->version());
        self::assertSame([$list->id], array_map(static fn (ShoppingList $list): string => $list->id, $this->lists->listsOf('account-1')));
        self::assertSame([], $this->lists->listsOf('account-2'));
    }

    public function testAnotherOwnersListAnswersAsAMissingOne(): void
    {
        $list = $this->lists->create('account-1', 'December', Shop::at());

        foreach ([$list->id, str_repeat('0', 32)] as $id) {
            try {
                $this->lists->find($id, 'account-2');
                self::fail('Another owner finds nothing.');
            } catch (QuickOrderRefused $refused) {
                self::assertSame(\sprintf('No shopping list %s.', $id), $refused->getMessage());
            }
        }
    }

    public function testListsOfIsCutAtTheMost(): void
    {
        $lists = new ShoppingLists($this->store, [], 2);
        $lists->create('account-1', 'One', Shop::at());
        $lists->create('account-1', 'Two', Shop::at()->modify('+1 second'));

        $this->store->save(ShoppingList::create('account-1', 'Three', Shop::at()->modify('+2 seconds')));

        self::assertSame(['One', 'Two'], array_map(static fn (ShoppingList $list): string => $list->name(), $lists->listsOf('account-1')));
    }

    /**
     * @return iterable<string, array{Closure(ShoppingLists, Shop): mixed}>
     */
    public static function creations(): iterable
    {
        yield 'empty' => [static fn (ShoppingLists $lists): mixed => $lists->create('account-1', 'Two', Shop::at())];
        yield 'from the cart' => [static fn (ShoppingLists $lists): mixed => $lists->fromCart(Shop::cart(), 'account-1', 'Two', Shop::at())];
        yield 'from a past order' => [static fn (ShoppingLists $lists, Shop $shop): mixed => $lists->fromOrder($shop->pastOrder('account-1', ['DICE' => 1]), 'account-1', 'account-1', 'Two', Shop::at())];
        yield 'from a preview' => [static fn (ShoppingLists $lists, Shop $shop): mixed => $lists->fromPreview($shop->quickOrder->preview(Shop::cart(), 'DICE', PasteMode::Add), 'account-1', 'Two', Shop::at())];
    }

    /**
     * @param Closure(ShoppingLists, Shop): mixed $create
     */
    #[DataProvider('creations')]
    public function testAnOwnerKeepsNoMoreListsThanTheMost(Closure $create): void
    {
        $lists = new ShoppingLists($this->store, [], 1);
        $first = $lists->create('account-1', 'One', Shop::at());

        foreach ([$create, static fn (ShoppingLists $lists): mixed => $lists->duplicate($first->id, 'account-1', 'Two', Shop::at())] as $call) {
            try {
                $call($lists, $this->shop);
                self::fail('A second list is refused.');
            } catch (QuickOrderRefused $refused) {
                self::assertSame('An owner keeps at most 1 shopping lists.', $refused->getMessage());
            }
        }

        self::assertSame(1, $this->store->countOf('account-1'));
    }

    public function testAListFromTheCartLeavesOutTheLinesWithOptionValues(): void
    {
        $cart = Shop::cart();
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->put($cart, $dice, 3);
        $shirt = $cart->add($this->shirt(), 1, Catalogue::price(), LineConfiguration::of(['size' => OptionValue::chosen('m')]));

        $created = $this->lists->fromCart($cart, 'account-1', 'From the cart', Shop::at());

        self::assertEquals([new ShoppingListLine($dice, 3)], $created->list->lines());
        self::assertSame([$shirt->reference->value()], $created->skipped);
        self::assertSame(1, $this->store->find($created->list->id)?->version());
    }

    public function testAListFromAPastOrderBuysItAgain(): void
    {
        $past = $this->shop->pastOrder('customer-1', ['DICE' => 2, 'CARDS' => 10_000]);

        $created = $this->lists->fromOrder($past, 'customer-1', 'account-1', 'Again', Shop::at());

        self::assertEquals([new ShoppingListLine(Catalogue::product('DICE'), 2), new ShoppingListLine(Catalogue::product('CARDS'), 9_999)], $created->list->lines());
        self::assertSame('account-1', $created->list->owner);
        self::assertSame([], $created->skipped);
    }

    public function testAListFromAPastOrderStopsAtTheMostLines(): void
    {
        $quantities = [];

        for ($index = 1; $index <= ShoppingList::MAX_LINES + 1; ++$index) {
            $quantities['P'.$index] = 1;
        }

        $created = $this->lists->fromOrder($this->shop->pastOrder('c-1', $quantities), 'c-1', 'c-1', 'Big', Shop::at());

        self::assertCount(ShoppingList::MAX_LINES, $created->list->lines());
        self::assertSame(['product:P501'], $created->skipped);
    }

    public function testOnlyAPastOrderOfTheCustomerMakesAList(): void
    {
        $cart = Shop::cart('P-9');
        $cart->assignCustomer('c-1');

        foreach ([[$this->shop->pastOrder('c-1', ['DICE' => 1]), 'c-2', 'P-1'], [$cart, 'c-1', 'P-9']] as [$order, $customer, $number]) {
            try {
                $this->lists->fromOrder($order, $customer, 'c-1', 'Again', Shop::at());
                self::fail('No list is made.');
            } catch (QuickOrderRefused $refused) {
                self::assertSame(\sprintf('The order %s is not a past order of this customer.', $number), $refused->getMessage());
            }
        }

        $unowned = Shop::cart('P-8');
        $this->shop->put($unowned, $this->shop->catalogue->sell('DICE'), 1);
        $unowned->place(Shop::at());

        $this->expectException(QuickOrderRefused::class);

        $this->lists->fromOrder($unowned, 'c-1', 'c-1', 'Again', Shop::at());
    }

    public function testACancelledOrderMakesAList(): void
    {
        $past = $this->shop->pastOrder('c-1', ['DICE' => 1]);
        $past->cancel(Shop::at());

        self::assertCount(1, $this->lists->fromOrder($past, 'c-1', 'c-1', 'Again', Shop::at())->list->lines());
    }

    public function testAListFromAPreviewKeepsTheResolvedLines(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $preview = $this->shop->quickOrder->preview(Shop::cart(), "DICE;2\nNOPE\nDICE;1\n;;;", PasteMode::Add);

        $created = $this->lists->fromPreview($preview, 'account-1', 'Pasted', Shop::at());

        self::assertEquals([new ShoppingListLine($dice, 3)], $created->list->lines());
        self::assertSame(['NOPE', ''], $created->skipped);
        self::assertNotNull($this->store->find($created->list->id));
    }

    public function testAListIsRenamedChangedAndDuplicated(): void
    {
        $dice = Catalogue::product('DICE');
        $list = $this->lists->create('account-1', 'December', Shop::at());

        $this->lists->rename($list->id, 'account-1', 'January', Shop::at());
        $this->lists->set($list->id, 'account-1', $dice, 4, Shop::at());
        $this->lists->set($list->id, 'account-1', Catalogue::product('CARDS'), 1, Shop::at());
        $this->lists->removeLine($list->id, 'account-1', Catalogue::product('CARDS'), Shop::at());

        $copy = $this->lists->duplicate($list->id, 'account-1', 'January again', Shop::at());

        $stored = $this->lists->find($list->id, 'account-1');
        self::assertSame('January', $stored->name());
        self::assertEquals([new ShoppingListLine($dice, 4)], $stored->lines());
        self::assertSame(5, $stored->version());
        self::assertEquals($stored->lines(), $this->lists->find($copy->id, 'account-1')->lines());
        self::assertSame(1, $copy->version());
    }

    public function testAListIsRemovedByItsOwnerOnly(): void
    {
        $list = $this->lists->create('account-1', 'December', Shop::at());

        try {
            $this->lists->remove($list->id, 'account-2');
            self::fail('Another owner removes nothing.');
        } catch (QuickOrderRefused) {
            self::assertNotNull($this->store->find($list->id));
        }

        $this->lists->remove($list->id, 'account-1');

        self::assertNull($this->store->find($list->id));
    }

    public function testCopyingReportsWhatBecameOfEachLineAndLeavesTheSourceIntact(): void
    {
        $french = $this->shop->catalogue->sell('GAME-FR');
        $english = $this->shop->catalogue->sell('GAME-EN');
        $expansion = $this->shop->catalogue->sell('EXPANSION');
        $ticket = SellableReference::of('ticket', 'gala');
        $club = $this->lists->create('account-1', 'Club suggestions', Shop::at());
        $december = $this->lists->create('account-1', 'December purchases', Shop::at());
        $this->lists->set($club->id, 'account-1', $french, 2, Shop::at());
        $this->lists->set($club->id, 'account-1', $english, 3, Shop::at());
        $this->lists->set($club->id, 'account-1', $expansion, 1, Shop::at());
        $this->lists->set($club->id, 'account-1', $ticket, 1, Shop::at());
        $this->lists->set($december->id, 'account-1', $french, 1, Shop::at());

        $this->shop->catalogue->stopSelling('EXPANSION');

        $copied = $this->lists->copy($club->id, $december->id, 'account-1', [$french, $english, $expansion, $ticket, Catalogue::product('ABSENT')], Shop::cart(), Shop::at());

        self::assertEquals([
            new CopiedLine($french, CopyOutcome::AlreadyPresent),
            new CopiedLine($english, CopyOutcome::Added),
            new CopiedLine($expansion, CopyOutcome::NotFound),
            new CopiedLine($ticket, CopyOutcome::NotFound),
            new CopiedLine(Catalogue::product('ABSENT'), CopyOutcome::NotFound),
        ], $copied);
        self::assertEquals([new ShoppingListLine($french, 1), new ShoppingListLine($english, 3)], $this->lists->find($december->id, 'account-1')->lines());
        self::assertCount(4, $this->lists->find($club->id, 'account-1')->lines());
    }

    public function testCopyingAnswersForAReservedProductAsForAMissingOne(): void
    {
        $reserved = $this->shop->catalogue->sell('SECRET');
        $held = $this->shop->catalogue->sell('SECRET-HELD');
        $missing = Catalogue::product('MISSING');
        $this->shop->door->reserve('SECRET');
        $this->shop->door->reserve('SECRET-HELD');

        $source = $this->lists->create('account-1', 'Source', Shop::at());
        $target = $this->lists->create('account-1', 'Target', Shop::at());

        foreach ([$reserved, $held, $missing] as $reference) {
            $this->lists->set($source->id, 'account-1', $reference, 2, Shop::at());
        }

        $this->lists->set($target->id, 'account-1', $held, 1, Shop::at());

        self::assertEquals([
            new CopiedLine($reserved, CopyOutcome::NotFound),
            new CopiedLine($held, CopyOutcome::NotFound),
            new CopiedLine($missing, CopyOutcome::NotFound),
        ], $this->lists->copy($source->id, $target->id, 'account-1', [$reserved, $held, $missing], Shop::cart(), Shop::at()));
        self::assertEquals([new ShoppingListLine($held, 1)], $this->lists->find($target->id, 'account-1')->lines());

        $cart = Shop::cart();
        $cart->assignCustomer('member');

        self::assertEquals([
            new CopiedLine($reserved, CopyOutcome::Added),
            new CopiedLine($held, CopyOutcome::AlreadyPresent),
            new CopiedLine($missing, CopyOutcome::NotFound),
        ], $this->lists->copy($source->id, $target->id, 'account-1', [$reserved, $held, $missing], $cart, Shop::at()));
        self::assertEquals([new ShoppingListLine($held, 1), new ShoppingListLine($reserved, 2)], $this->lists->find($target->id, 'account-1')->lines());
    }

    public function testWithoutAnAdmissionNothingIsReserved(): void
    {
        $lists = new ShoppingLists($this->store, [$this->shop->catalogue]);
        $dice = $this->shop->catalogue->sell('DICE');
        $source = $lists->create('account-1', 'Source', Shop::at());
        $target = $lists->create('account-1', 'Target', Shop::at());
        $lists->set($source->id, 'account-1', $dice, 1, Shop::at());

        self::assertEquals([new CopiedLine($dice, CopyOutcome::Added)], $lists->copy($source->id, $target->id, 'account-1', [$dice], Shop::cart(), Shop::at()));
    }

    public function testCopyingIntoAFullListReportsIt(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $source = $this->lists->create('account-1', 'Source', Shop::at());
        $this->lists->set($source->id, 'account-1', $dice, 1, Shop::at());
        $full = ShoppingList::create('account-1', 'Full', Shop::at());

        for ($index = 0; $index < ShoppingList::MAX_LINES; ++$index) {
            $full->set(Catalogue::product('P'.$index), 1, Shop::at());
        }

        $this->store->save($full);

        self::assertEquals([new CopiedLine($dice, CopyOutcome::ListFull)], $this->lists->copy($source->id, $full->id, 'account-1', [$dice], Shop::cart(), Shop::at()));
    }

    public function testCopyingBetweenListsOfAnotherOwnerIsRefused(): void
    {
        $mine = $this->lists->create('account-1', 'Mine', Shop::at());
        $theirs = $this->lists->create('account-2', 'Theirs', Shop::at());

        $this->expectException(QuickOrderRefused::class);

        $this->lists->copy($mine->id, $theirs->id, 'account-1', [], Shop::cart(), Shop::at());
    }

    public function testWithoutAResolverNothingCopies(): void
    {
        $lists = new ShoppingLists($this->store);
        $source = $lists->create('account-1', 'Source', Shop::at());
        $target = $lists->create('account-1', 'Target', Shop::at());
        $lists->set($source->id, 'account-1', Catalogue::product('DICE'), 1, Shop::at());

        self::assertSame(CopyOutcome::NotFound, $lists->copy($source->id, $target->id, 'account-1', [Catalogue::product('DICE')], Shop::cart(), Shop::at())[0]->outcome);
    }

    private function shirt(): Sellable
    {
        return Sellable::of(Catalogue::product('SHIRT'), 'Shirt', Catalogue::price(), 'goods', OptionSet::of(OptionDefinition::choice('size', 'Size', [OptionChoice::of('m', 'Medium')])));
    }
}
