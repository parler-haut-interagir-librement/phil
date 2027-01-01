<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Application;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\LineConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\OptionChoice;
use Phil\CommerceBundle\Domain\ValueObject\OptionDefinition;
use Phil\CommerceBundle\Domain\ValueObject\OptionSet;
use Phil\CommerceBundle\Domain\ValueObject\OptionValue;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Domain\ValueObject\TextConstraints;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Domain\AppliedLine;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\LineOutcome;
use Phil\CommerceQuickOrderBundle\Domain\LineStatus;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;
use Phil\CommerceQuickOrderBundle\Domain\QuickOrderLine;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use Phil\CommerceQuickOrderBundle\Domain\ThrottledAction;
use Phil\CommerceQuickOrderBundle\Domain\WantedLine;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Catalogue;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Shop;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Throttle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(QuickOrder::class)]
#[CoversClass(WantedLine::class)]
final class QuickOrderTest extends TestCase
{
    private Shop $shop;

    private Order $cart;

    protected function setUp(): void
    {
        $this->shop = new Shop();
        $this->cart = Shop::cart();
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function refusedLimits(): iterable
    {
        yield 'no line' => [0, 65_536];
        yield 'more lines than a list' => [501, 65_536];
        yield 'under 1 KiB' => [500, 1_023];
        yield 'over 1 MiB' => [500, 1_048_577];
    }

    #[DataProvider('refusedLimits')]
    public function testTheLimitsAreBounded(int $maxLines, int $maxBytes): void
    {
        $this->expectException(QuickOrderRefused::class);

        new Shop($maxLines, $maxBytes);
    }

    public function testTheBoundsOfTheLimitsAreAllowed(): void
    {
        new Shop(1, 1_024);
        new Shop(500, 1_048_576);
        $this->expectNotToPerformAssertions();
    }

    public function testTheMessagesOfTheLimitsNameTheValue(): void
    {
        try {
            new Shop(0);
            self::fail('No line is refused.');
        } catch (QuickOrderRefused $quickOrderRefused) {
            self::assertSame('A paste holds 1 to 500 lines; 0 is not.', $quickOrderRefused->getMessage());
        }

        $this->expectExceptionMessageIs('A paste holds 1 024 to 1 048 576 bytes; 1023 is not.');

        new Shop(500, 1_023);
    }

    public function testTheLimitsGivenAreThoseOfThePaste(): void
    {
        $shop = new Shop(1, 1_024);

        try {
            $shop->quickOrder->preview($this->cart, "A\nB", PasteMode::Add);
            self::fail('Two lines are refused.');
        } catch (QuickOrderRefused $quickOrderRefused) {
            self::assertSame('A paste holds at most 1 lines.', $quickOrderRefused->getMessage());
        }

        $this->expectExceptionMessageIs('A paste holds at most 1024 bytes.');

        $shop->quickOrder->preview($this->cart, str_repeat('A', 1_025), PasteMode::Add);
    }

    public function testAPreviewShowsEachLineAndWritesNothing(): void
    {
        $dice = $this->shop->catalogue->sell('DICE', 'Dice set');
        $this->shop->catalogue->sell('CARDS');
        $this->shop->put($this->cart, $dice, 2);

        $preview = $this->shop->quickOrder->preview($this->cart, "DICE;5\nNOPE\nCARDS 3\nbad;row;here", PasteMode::SetTo);

        self::assertSame(PasteMode::SetTo, $preview->mode);
        [$first, $second, $third, $fourth] = array_column($preview->lines, 'key');
        self::assertEquals([
            new QuickOrderLine(1, 'DICE', 5, LineStatus::Resolved, [$dice], 'Dice set', 2, 5, key: $first),
            new QuickOrderLine(2, 'NOPE', 1, LineStatus::Unknown, [Catalogue::product('NOPE')], key: $second),
            new QuickOrderLine(3, 'CARDS', 3, LineStatus::Resolved, [Catalogue::product('CARDS')], 'Product CARDS', 0, 3, key: $third),
            new QuickOrderLine(4, '', null, LineStatus::Unreadable, key: $fourth),
        ], $preview->lines);
        self::assertSame(2, $this->cart->line($dice)?->quantity);
        self::assertNull($this->cart->line(Catalogue::product('CARDS')));
    }

    public function testALineAfterAnUnreadableOneIsStillLookedUp(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');

        $lines = $this->shop->quickOrder->preview($this->cart, "bad;row;here\nDICE;2", PasteMode::Add)->lines;

        self::assertSame([LineStatus::Unreadable, LineStatus::Resolved], [$lines[0]->status, $lines[1]->status]);
        self::assertEquals([$dice], $lines[1]->candidates);
    }

    public function testALineNotResolvedHoldsNothingInTheCart(): void
    {
        $line = $this->shop->quickOrder->preview($this->cart, 'NOPE', PasteMode::Add)->lines[0];

        self::assertSame(0, $line->inCart);
        self::assertNull($line->resulting);
    }

    public function testAddShowsTheSum(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->put($this->cart, $dice, 2);

        $line = $this->shop->quickOrder->preview($this->cart, 'DICE;5', PasteMode::Add)->lines[0];

        self::assertSame(2, $line->inCart);
        self::assertSame(7, $line->resulting);
    }

    public function testACodeNoOneAnswersIsUnknown(): void
    {
        $this->shop->codes->answer('NOPE');

        $lines = $this->shop->quickOrder->preview($this->cart, 'NOPE', PasteMode::Add)->lines;

        self::assertEquals([new QuickOrderLine(1, 'NOPE', 1, LineStatus::Unknown, key: $lines[0]->key)], $lines);
    }

    public function testACodeOfATypeNoResolverSellsIsUnknown(): void
    {
        $ticket = SellableReference::of('ticket', 'gala');
        $this->shop->codes->answer('GALA', $ticket);

        self::assertSame(LineStatus::Unknown, $this->shop->quickOrder->preview($this->cart, 'GALA', PasteMode::Add)->lines[0]->status);
    }

    public function testACodeSeveralAnswerIsAmbiguousWithItsCandidates(): void
    {
        $french = $this->shop->catalogue->sell('GAME-FR');
        $english = $this->shop->catalogue->sell('GAME-EN');
        $this->shop->codes->answer('GAME', $french, $english, $french);

        $lines = $this->shop->quickOrder->preview($this->cart, 'GAME;2', PasteMode::Add)->lines;
        self::assertNotSame('', $lines[0]->key);
        self::assertEquals([new QuickOrderLine(1, 'GAME', 2, LineStatus::Ambiguous, [$french, $english], key: $lines[0]->key)], $lines);
    }

    public function testACandidateWithOptionValuesIsLookedUpWithout(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->codes->answer('D', SellableReference::of('product', 'DICE', '0123456789abcdef'));

        self::assertEquals([$dice], $this->shop->quickOrder->preview($this->cart, 'D', PasteMode::Add)->lines[0]->candidates);
    }

    public function testASellableTheChannelDoesNotSellIsUnavailable(): void
    {
        $this->shop->catalogue->sell('DICE');
        $this->shop->catalogue->withhold('DICE');

        $line = $this->shop->quickOrder->preview($this->cart, 'DICE', PasteMode::Add)->lines[0];

        self::assertSame(LineStatus::Unavailable, $line->status);
        self::assertNull($line->resulting);
    }

    public function testLinesOfTheSameSellableCountTogether(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->codes->answer('4006381333931', $dice);
        $this->shop->put($this->cart, $dice, 1);

        $lines = $this->shop->quickOrder->preview($this->cart, "DICE;2\n4006381333931;3", PasteMode::Add)->lines;

        self::assertSame([3, 6, 6], [$lines[1]->quantity, $lines[0]->resulting, $lines[1]->resulting]);
        self::assertSame('4006381333931', $lines[1]->code);
    }

    public function testMoreUnitsThanALineHoldsAreRefusedOnEachLineOfTheSellable(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->catalogue->sell('CARDS');
        $this->shop->put($this->cart, $dice, 9_000);

        $lines = $this->shop->quickOrder->preview($this->cart, "DICE;500\nCARDS\nDICE;500", PasteMode::Add)->lines;

        self::assertSame([LineStatus::QuantityRefused, LineStatus::Resolved, LineStatus::QuantityRefused], array_map(static fn (QuickOrderLine $line): LineStatus => $line->status, $lines));
        self::assertNull($lines[0]->resulting);
        self::assertSame(9_000, $lines[0]->inCart);
        self::assertSame(LineStatus::Resolved, $this->shop->quickOrder->preview($this->cart, "DICE;499\nDICE;500", PasteMode::Add)->lines[0]->status);
    }

    public function testMoreUnitsThanAnOrderMayHoldAreRefused(): void
    {
        $course = $this->shop->catalogue->sell('COURSE');
        $this->shop->catalogue->limit('COURSE', 1);

        self::assertSame([LineStatus::QuantityRefused, null], [$this->shop->quickOrder->preview($this->cart, 'COURSE;2', PasteMode::Add)->lines[0]->status, $this->shop->quickOrder->preview($this->cart, 'COURSE;2', PasteMode::Add)->lines[0]->resulting]);
        self::assertEquals([new AppliedLine(1, 'COURSE', LineOutcome::Added, LineStatus::Resolved, $course, 1, asked: 1, maximum: 1)], $this->shop->quickOrder->apply($this->cart, 'COURSE', PasteMode::Add, Shop::at()));
        self::assertSame([LineOutcome::Refused, LineStatus::QuantityRefused], [($again = $this->shop->quickOrder->apply($this->cart, 'COURSE', PasteMode::Add, Shop::at())[0])->outcome, $again->status]);
        self::assertSame(1, $this->cart->line($course)?->quantity);
    }

    public function testALimitTheOptionsOfTheCartReachIsRefusedAfterThePreview(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $this->cart->add(Sellable::of($dice, 'Dice', Catalogue::price(), 'goods')->withOptions(OptionSet::of(OptionDefinition::text('name', 'Name', TextConstraints::of(12)))), 2, Catalogue::price(), LineConfiguration::of(['name' => OptionValue::chosen('Bob')]));
        $this->shop->catalogue->limit('DICE', 2);

        $applied = $this->shop->quickOrder->apply($this->cart, 'DICE', PasteMode::Add, Shop::at());

        self::assertSame([LineOutcome::Refused, LineStatus::QuantityRefused], [$applied[0]->outcome, $applied[0]->status]);
        self::assertNull($this->cart->line($dice));
    }

    public function testApplyAddsChangesAndReportsEachLine(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $cards = $this->shop->catalogue->sell('CARDS');
        $meeple = $this->shop->catalogue->sell('MEEPLE');
        $this->shop->put($this->cart, $dice, 2);
        $this->shop->put($this->cart, $meeple, 4);

        $applied = $this->shop->quickOrder->apply($this->cart, "DICE;5\nCARDS;3\nNOPE\nMEEPLE;4", PasteMode::SetTo, Shop::at());

        self::assertEquals([
            new AppliedLine(1, 'DICE', LineOutcome::Changed, LineStatus::Resolved, $dice, 5, asked: 5),
            new AppliedLine(2, 'CARDS', LineOutcome::Added, LineStatus::Resolved, $cards, 3, asked: 3),
            new AppliedLine(3, 'NOPE', LineOutcome::Refused, LineStatus::Unknown, asked: 1),
            new AppliedLine(4, 'MEEPLE', LineOutcome::Unchanged, LineStatus::Resolved, $meeple, 4, asked: 4),
        ], $applied);
        self::assertSame(5, $this->cart->line($dice)?->quantity);
        self::assertSame(3, $this->cart->line($cards)?->quantity);
    }

    public function testPastingTheSameListTwiceInSetToLeavesTheCartAsTheFirstPasteDid(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->put($this->cart, $dice, 2);

        $this->shop->quickOrder->apply($this->cart, 'DICE;5', PasteMode::SetTo, Shop::at());

        $second = $this->shop->quickOrder->apply($this->cart, 'DICE;5', PasteMode::SetTo, Shop::at());

        self::assertSame(LineOutcome::Unchanged, $second[0]->outcome);
        self::assertSame(5, $this->cart->line($dice)?->quantity);
    }

    public function testAddAddsToTheLineInTheCart(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->put($this->cart, $dice, 2);

        $applied = $this->shop->quickOrder->apply($this->cart, "DICE;5\nDICE;1", PasteMode::Add, Shop::at());

        self::assertEquals(new AppliedLine(1, 'DICE', LineOutcome::Added, LineStatus::Resolved, $dice, 8, asked: 5), $applied[0]);
        self::assertEquals(new AppliedLine(2, 'DICE', LineOutcome::Added, LineStatus::Resolved, $dice, 8, asked: 1), $applied[1]);
        self::assertSame(8, $this->cart->line($dice)?->quantity);
    }

    /**
     * The buyer chose the edition of a line, then went back to the paste: the choice follows its line, wherever it now
     * is, and never goes to another.
     */
    public function testAChoiceFollowsTheTextOfItsLineNotItsNumber(): void
    {
        $this->shop->codes->answer('GAME', $this->shop->catalogue->sell('GAME-FR'), $this->shop->catalogue->sell('GAME-EN'));
        $this->shop->codes->answer('DECK', $this->shop->catalogue->sell('DECK-FR'), $this->shop->catalogue->sell('DECK-EN'));
        [$choice] = $this->keys("GAME;2\nDECK");
        $choices = [$choice => 'product:GAME-EN'];
        $statuses = fn (string $pasted): array => array_map(static fn (AppliedLine $line): LineStatus => $line->status, $this->shop->quickOrder->apply($this->cart, $pasted, PasteMode::Add, Shop::at(), $choices));

        self::assertSame([LineStatus::Ambiguous, LineStatus::Resolved], $statuses("DECK\nGAME;2"), 'a line put before it');
        self::assertSame([LineStatus::Ambiguous], $statuses('DECK'), 'the line taken away');
        self::assertSame([LineStatus::Ambiguous], $statuses('GAME;3'), 'the line edited');
        self::assertSame([LineStatus::Ambiguous, LineStatus::Ambiguous], $statuses("GAME;2\nGAME;2"), 'a twin added');
    }

    public function testLinesThatAreTheSameHaveTheirOwnKeys(): void
    {
        $this->shop->codes->answer('GAME', $this->shop->catalogue->sell('GAME-FR'), $this->shop->catalogue->sell('GAME-EN'));
        [$first, $second, $other] = $this->keys("GAME;2\nGAME;2\nGAME;3");

        self::assertCount(3, array_unique([$first, $second, $other]));

        $applied = $this->shop->quickOrder->apply($this->cart, "GAME;2\nGAME;2\nGAME;3", PasteMode::Add, Shop::at(), [$second => 'product:GAME-EN']);
        self::assertSame([LineStatus::Ambiguous, LineStatus::Resolved, LineStatus::Ambiguous], array_map(static fn (AppliedLine $line): LineStatus => $line->status, $applied));
    }

    public function testTheChosenCandidateOfAnAmbiguousCodeIsAdded(): void
    {
        $french = $this->shop->catalogue->sell('GAME-FR');
        $english = $this->shop->catalogue->sell('GAME-EN');
        $this->shop->codes->answer('GAME', $french, $english);

        [$two, $one] = $this->keys("GAME;2\nGAME");
        $applied = $this->shop->quickOrder->apply($this->cart, "GAME;2\nGAME", PasteMode::Add, Shop::at(), [$two => 'product:GAME-EN', $one => 'product:OTHER']);

        self::assertEquals(new AppliedLine(1, 'GAME', LineOutcome::Added, LineStatus::Resolved, $english, 2, asked: 2), $applied[0]);
        self::assertEquals(new AppliedLine(2, 'GAME', LineOutcome::Refused, LineStatus::Ambiguous, asked: 1), $applied[1]);
        self::assertNull($this->cart->line($french));
    }

    public function testAChoiceNeverReplacesTheOneCandidateOfACode(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->catalogue->sell('GOLD');

        $applied = $this->shop->quickOrder->apply($this->cart, 'DICE', PasteMode::Add, Shop::at(), [$this->keys('DICE')[0] => 'product:GOLD']);

        self::assertSame($dice->value(), $applied[0]->reference?->value());
        self::assertNull($this->cart->line(Catalogue::product('GOLD')));
    }

    public function testASellableThatNeedsOptionValuesIsRefused(): void
    {
        $this->shop->catalogue->sell('SHIRT');
        $this->shop->catalogue->requireOptions('SHIRT');

        $dice = $this->shop->catalogue->sell('DICE');

        $applied = $this->shop->quickOrder->apply($this->cart, "SHIRT\nDICE", PasteMode::Add, Shop::at());

        self::assertEquals(new AppliedLine(1, 'SHIRT', LineOutcome::Refused, LineStatus::NeedsOptions, Catalogue::product('SHIRT'), asked: 1), $applied[0]);
        self::assertSame(1, $this->cart->line($dice)?->quantity);
    }

    public function testASellableWithdrawnAfterThePreviewIsRefusedAsUnknown(): void
    {
        $this->shop->catalogue->sell('DICE');
        $this->shop->catalogue->resolvesOnly('DICE', 1);

        $applied = $this->shop->quickOrder->apply($this->cart, 'DICE', PasteMode::Add, Shop::at());

        self::assertEquals(new AppliedLine(1, 'DICE', LineOutcome::Refused, LineStatus::Unknown, Catalogue::product('DICE'), asked: 1), $applied[0]);
    }

    public function testASellableNoLongerSoldAfterThePreviewIsRefusedAsUnavailable(): void
    {
        $this->shop->catalogue->sell('DICE');
        $this->shop->catalogue->orderableOnly('DICE', 1);

        $applied = $this->shop->quickOrder->apply($this->cart, 'DICE', PasteMode::Add, Shop::at());

        self::assertEquals(new AppliedLine(1, 'DICE', LineOutcome::Refused, LineStatus::Unavailable, Catalogue::product('DICE'), asked: 1), $applied[0]);
    }

    public function testAnOrderNoLongerACartTakesNothing(): void
    {
        $this->shop->catalogue->sell('DICE');
        $this->cart->cancel(Shop::at());

        foreach ([
            fn (): mixed => $this->shop->quickOrder->preview($this->cart, 'DICE', PasteMode::Add),
            fn (): mixed => $this->shop->quickOrder->apply($this->cart, 'DICE', PasteMode::Add, Shop::at()),
            fn (): mixed => $this->shop->quickOrder->scan($this->cart, 'DICE', Shop::at()),
            fn (): mixed => $this->shop->quickOrder->previewReorder($this->shop->pastOrder('c-1', ['DICE' => 1]), 'c-1', $this->cart, PasteMode::Add),
            fn (): mixed => $this->shop->quickOrder->reorder($this->shop->pastOrder('c-1', ['DICE' => 1]), 'c-1', $this->cart, PasteMode::Add, Shop::at()),
            fn (): mixed => $this->shop->quickOrder->previewList(ShoppingList::create('c-1', 'List', Shop::at()), $this->cart, PasteMode::Add),
            fn (): mixed => $this->shop->quickOrder->load(ShoppingList::create('c-1', 'List', Shop::at()), $this->cart, PasteMode::Add, Shop::at()),
        ] as $call) {
            try {
                $call();
                self::fail('A cancelled order takes nothing.');
            } catch (QuickOrderRefused $refused) {
                self::assertSame('The order C-1 is no longer a cart: nothing is added to it.', $refused->getMessage());
            }
        }
    }

    public function testPastesAndScansAreHeldToTheBuyersRate(): void
    {
        $throttle = new Throttle();
        $shop = new Shop(throttle: $throttle);
        $past = $shop->pastOrder('c-1', ['DICE' => 1]);

        $shop->quickOrder->preview($this->cart, 'DICE', PasteMode::Add);
        $shop->quickOrder->apply($this->cart, 'DICE', PasteMode::Add, Shop::at());
        $shop->quickOrder->scan($this->cart, 'DICE', Shop::at());
        $shop->quickOrder->previewList(ShoppingList::create('c-1', 'List', Shop::at()), $this->cart, PasteMode::Add);
        $shop->quickOrder->load(ShoppingList::create('c-1', 'List', Shop::at()), $this->cart, PasteMode::Add, Shop::at());
        $shop->quickOrder->previewReorder($past, 'c-1', $this->cart, PasteMode::Add);
        $shop->quickOrder->reorder($past, 'c-1', $this->cart, PasteMode::Add, Shop::at());

        self::assertSame([ThrottledAction::Paste, ThrottledAction::Paste, ThrottledAction::Scan], $throttle->held);
        self::assertSame([1, 1, 1], $throttle->amounts);
    }

    public function testAPasteWeighsItsLines(): void
    {
        $throttle = new Throttle();
        $shop = new Shop(throttle: $throttle);

        $shop->quickOrder->preview($this->cart, "DICE\n\nCARDS 2\nNONE", PasteMode::Add);
        $shop->quickOrder->apply($this->cart, "DICE\nCARDS", PasteMode::Add, Shop::at());
        $shop->quickOrder->preview($this->cart, " \n", PasteMode::Add);

        self::assertSame([3, 2, 1], $throttle->amounts);
    }

    public function testAPasteTooLongIsRefusedBeforeItIsCounted(): void
    {
        $throttle = new Throttle();
        $shop = new Shop(throttle: $throttle);

        try {
            $shop->quickOrder->preview($this->cart, str_repeat("DICE\n", QuickOrder::MAX_LINES + 1), PasteMode::Add);
            self::fail('The paste holds too many lines.');
        } catch (QuickOrderRefused) {
        }

        self::assertSame([], $throttle->held);
    }

    public function testARefusedPasteChangesNothing(): void
    {
        $shop = new Shop(throttle: new Throttle(0));

        foreach ([
            fn (): mixed => $shop->quickOrder->preview($this->cart, 'DICE', PasteMode::Add),
            fn (): mixed => $shop->quickOrder->apply($this->cart, 'DICE', PasteMode::Add, Shop::at()),
            fn (): mixed => $shop->quickOrder->scan($this->cart, 'DICE', Shop::at()),
        ] as $call) {
            try {
                $call();
                self::fail('The throttle refuses it.');
            } catch (RuntimeException $refused) {
                self::assertSame('Too many requests.', $refused->getMessage());
            }
        }

        self::assertSame([], $this->cart->lines());
    }

    public function testAScanAddsOneUnit(): void
    {
        $dice = $this->shop->catalogue->sell('DICE');

        $this->shop->quickOrder->scan($this->cart, 'DICE', Shop::at());
        $second = $this->shop->quickOrder->scan($this->cart, " DICE\n", Shop::at());

        self::assertEquals(new AppliedLine(1, 'DICE', LineOutcome::Added, LineStatus::Resolved, $dice, 2, asked: 1), $second);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableScans(): iterable
    {
        yield 'two codes' => ['DICE CARDS'];
        yield 'a code and a quantity' => ["DICE\t5"];
        yield 'nothing' => [''];
        yield 'a code too long' => [str_repeat('x', 129)];
    }

    #[DataProvider('unreadableScans')]
    public function testAScanReadsOneCodeOnly(string $scan): void
    {
        $this->shop->catalogue->sell('DICE');

        self::assertEquals(new AppliedLine(1, '', LineOutcome::Refused, LineStatus::Unreadable), $this->shop->quickOrder->scan($this->cart, $scan, Shop::at()));
        self::assertTrue($this->cart->isEmpty());
    }

    public function testTheLongestCodeIsScanned(): void
    {
        $code = str_repeat('x', 128);
        $this->shop->catalogue->sell($code);

        self::assertSame(LineOutcome::Added, $this->shop->quickOrder->scan($this->cart, $code, Shop::at())->outcome);
    }

    public function testAPastOrderIsBoughtAgainLineByLine(): void
    {
        $past = $this->shop->pastOrder('c-1', ['DICE' => 2, 'CARDS' => 1]);
        $this->shop->catalogue->stopSelling('CARDS');
        $this->shop->put($this->cart, Catalogue::product('DICE'), 1);

        $preview = $this->shop->quickOrder->previewReorder($past, 'c-1', $this->cart, PasteMode::Add);
        self::assertSame([LineStatus::Resolved, LineStatus::Unknown], array_map(static fn (QuickOrderLine $line): LineStatus => $line->status, $preview->lines));
        self::assertSame(['product:DICE', 'product:CARDS'], array_map(static fn (QuickOrderLine $line): string => $line->code, $preview->lines));
        self::assertSame(3, $preview->lines[0]->resulting);

        $applied = $this->shop->quickOrder->reorder($past, 'c-1', $this->cart, PasteMode::SetTo, Shop::at());
        self::assertEquals(new AppliedLine(1, 'product:DICE', LineOutcome::Changed, LineStatus::Resolved, Catalogue::product('DICE'), 2, asked: 2), $applied[0]);
        self::assertEquals(new AppliedLine(2, 'product:CARDS', LineOutcome::Refused, LineStatus::Unknown, asked: 1), $applied[1]);
    }

    public function testACancelledOrderIsBoughtAgainToo(): void
    {
        $past = $this->shop->pastOrder('c-1', ['DICE' => 2]);
        $past->cancel(Shop::at());

        self::assertSame(LineOutcome::Added, $this->shop->quickOrder->reorder($past, 'c-1', $this->cart, PasteMode::Add, Shop::at())[0]->outcome);
    }

    public function testALineWithOptionValuesIsLeftOutOfAReorder(): void
    {
        $past = Shop::cart('P-1');
        $past->assignCustomer('c-1');

        $shirt = Sellable::of(Catalogue::product('SHIRT'), 'Shirt', Catalogue::price(), 'goods', OptionSet::of(OptionDefinition::choice('size', 'Size', [OptionChoice::of('m', 'Medium')])));
        $line = $past->add($shirt, 1, Catalogue::price(), LineConfiguration::of(['size' => OptionValue::chosen('m')]));
        $past->place(Shop::at());
        $this->shop->catalogue->sell('SHIRT');

        $preview = $this->shop->quickOrder->previewReorder($past, 'c-1', $this->cart, PasteMode::Add);

        self::assertEquals([new QuickOrderLine(1, $line->reference->value(), 1, LineStatus::NeedsOptions, [$line->reference])], $preview->lines);
    }

    /**
     * @return iterable<string, array{string|null, string, bool}>
     */
    public static function ordersNotToReorder(): iterable
    {
        yield 'another customer' => ['c-2', 'c-1', true];
        yield 'no customer' => [null, 'c-1', true];
        yield 'still a cart' => ['c-1', 'c-1', false];
    }

    #[DataProvider('ordersNotToReorder')]
    public function testOnlyAPastOrderOfTheCustomerIsBoughtAgain(?string $owner, string $customer, bool $placed): void
    {
        $past = Shop::cart('P-1');
        $past->assignCustomer($owner);

        $this->shop->put($past, $this->shop->catalogue->sell('DICE'), 1);

        if ($placed) {
            $past->place(Shop::at());
        }

        foreach ([
            fn (): mixed => $this->shop->quickOrder->previewReorder($past, $customer, $this->cart, PasteMode::Add),
            fn (): mixed => $this->shop->quickOrder->reorder($past, $customer, $this->cart, PasteMode::Add, Shop::at()),
        ] as $call) {
            try {
                $call();
                self::fail('The order is not bought again.');
            } catch (QuickOrderRefused $refused) {
                self::assertSame('The order P-1 is not a past order of this customer.', $refused->getMessage());
            }
        }

        self::assertTrue($this->cart->isEmpty());
    }

    public function testAListShowsWhatTheCartHoldsAndWouldHold(): void
    {
        $game = $this->shop->catalogue->sell('GAME');
        $dice = $this->shop->catalogue->sell('DICE');
        $this->shop->put($this->cart, $game, 6);
        $this->shop->put($this->cart, $dice, 1);

        $list = ShoppingList::create('c-1', 'Draft', Shop::at());
        $list->set($game, 2, Shop::at());
        $list->set(Catalogue::product('GONE'), 1, Shop::at());

        $preview = $this->shop->quickOrder->previewList($list, $this->cart, PasteMode::SetTo);
        self::assertEquals([
            new QuickOrderLine(1, 'product:GAME', 2, LineStatus::Resolved, [$game], 'Product GAME', 6, 2),
            new QuickOrderLine(2, 'product:GONE', 1, LineStatus::Unknown, [Catalogue::product('GONE')]),
        ], $preview->lines);

        $applied = $this->shop->quickOrder->load($list, $this->cart, PasteMode::SetTo, Shop::at());
        self::assertSame([LineOutcome::Changed, LineOutcome::Refused], array_map(static fn (AppliedLine $line): LineOutcome => $line->outcome, $applied));
        self::assertSame(2, $this->cart->line($game)?->quantity);
        self::assertSame(1, $this->cart->line($dice)?->quantity, 'The cart keeps the lines the list does not name.');
    }

    /**
     * The lines of a reserved and of an unknown product, asked for by the same code, compared whole.
     */
    public function testAReservedProductGetsTheLineOfAnUnknownCode(): void
    {
        $shop = new Shop();
        $shop->catalogue->sell('CLUB');
        $shop->door->reserve('CLUB');
        $shop->codes->answer('4006381333931', Catalogue::product('CLUB'));

        $empty = new Shop();
        $empty->codes->answer('CLUB');
        $empty->codes->answer('4006381333931');

        $pasted = "CLUB;2\n4006381333931";

        self::assertEquals($empty->quickOrder->preview(Shop::cart(), $pasted, PasteMode::Add), $shop->quickOrder->preview(Shop::cart(), $pasted, PasteMode::Add));

        $cart = Shop::cart();
        $choices = [$this->keys($pasted)[0] => 'product:CLUB'];
        self::assertEquals($empty->quickOrder->apply(Shop::cart(), $pasted, PasteMode::SetTo, Shop::at(), $choices), $shop->quickOrder->apply($cart, $pasted, PasteMode::SetTo, Shop::at(), $choices));
        self::assertEquals($empty->quickOrder->scan(Shop::cart(), 'CLUB', Shop::at()), $shop->quickOrder->scan($cart, 'CLUB', Shop::at()));
        self::assertTrue($cart->isEmpty());

        $member = Shop::cart();
        $member->assignCustomer('member');
        self::assertSame(LineOutcome::Added, $shop->quickOrder->scan($member, 'CLUB', Shop::at())->outcome);
    }

    public function testAListAndAPastOrderAnswerForAReservedProductAsForAWithdrawnOne(): void
    {
        $list = ShoppingList::create('ann', 'Club', Shop::at());
        $list->set(Catalogue::product('CLUB'), 2, Shop::at());

        $past = $this->shop->pastOrder('ann', ['CLUB' => 2]);

        $this->shop->catalogue->stopSelling('CLUB');
        $withdrawnList = $this->shop->quickOrder->previewList($list, $this->cart, PasteMode::Add);
        $withdrawnOrder = $this->shop->quickOrder->previewReorder($past, 'ann', $this->cart, PasteMode::Add);

        $this->shop->catalogue->sell('CLUB');
        $this->shop->door->reserve('CLUB');

        self::assertSame(LineStatus::Unknown, $withdrawnList->lines[0]->status);
        self::assertEquals($withdrawnList, $this->shop->quickOrder->previewList($list, $this->cart, PasteMode::Add));
        self::assertEquals($withdrawnOrder, $this->shop->quickOrder->previewReorder($past, 'ann', $this->cart, PasteMode::Add));
    }

    public function testWithoutAdmissionNothingIsReserved(): void
    {
        $quickOrder = new QuickOrder($this->shop->codes, $this->shop->modifier, [$this->shop->catalogue]);
        $this->shop->catalogue->sell('CLUB');
        $this->shop->door->reserve('CLUB');

        self::assertSame(LineStatus::Resolved, $quickOrder->preview($this->cart, 'CLUB', PasteMode::Add)->lines[0]->status);
    }

    /**
     * @return list<string> the keys the preview of a paste gives its lines
     */
    private function keys(string $pasted): array
    {
        return array_column($this->shop->quickOrder->preview($this->cart, $pasted, PasteMode::Add)->lines, 'key');
    }
}
