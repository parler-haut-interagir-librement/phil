<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Domain;

use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Domain\AppliedLine;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\LineOutcome;
use Phil\CommerceQuickOrderBundle\Domain\LineStatus;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;
use Phil\CommerceQuickOrderBundle\Domain\Quantity;
use Phil\CommerceQuickOrderBundle\Domain\QuickOrderLine;
use Phil\CommerceQuickOrderBundle\Domain\QuickOrderPreview;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Quantity::class)]
#[CoversClass(PasteMode::class)]
#[CoversClass(QuickOrderLine::class)]
#[CoversClass(QuickOrderPreview::class)]
#[CoversClass(AppliedLine::class)]
#[CoversClass(QuickOrderRefused::class)]
final class ValuesTest extends TestCase
{
    public function testAQuantityIsOneToTheMost(): void
    {
        self::assertFalse(Quantity::isValid(0));
        self::assertTrue(Quantity::isValid(1));
        self::assertTrue(Quantity::isValid(9_999));
        self::assertFalse(Quantity::isValid(10_000));
    }

    public function testSetToReplacesAndAddAdds(): void
    {
        self::assertSame(5, PasteMode::SetTo->resulting(2, 5));
        self::assertSame(7, PasteMode::Add->resulting(2, 5));
    }

    public function testOnlyAResolvedLineNamesItsReference(): void
    {
        $dice = SellableReference::of('product', 'dice');
        $resolved = new QuickOrderLine(1, 'dice', 2, LineStatus::Resolved, [$dice], 'Dice', 0, 2);
        $refused = new QuickOrderLine(2, 'dice', 20_000, LineStatus::QuantityRefused, [$dice]);
        $ambiguous = new QuickOrderLine(3, 'x', 1, LineStatus::Ambiguous, [$dice, SellableReference::of('product', 'cards')]);

        self::assertSame($dice, $resolved->reference());
        self::assertNull($refused->reference());
        self::assertNull($ambiguous->reference());
        self::assertNull(new QuickOrderLine(4, 'x', 1, LineStatus::Resolved)->reference());
        self::assertSame(0, new QuickOrderLine(5, 'x', 1, LineStatus::Unknown)->inCart);
    }

    public function testAPreviewSplitsTheResolvedLinesFromTheOthers(): void
    {
        $resolved = new QuickOrderLine(1, 'dice', 2, LineStatus::Resolved, [SellableReference::of('product', 'dice')]);
        $unknown = new QuickOrderLine(2, 'nope', 1, LineStatus::Unknown);
        $preview = new QuickOrderPreview(PasteMode::Add, [$unknown, $resolved]);

        self::assertSame([$resolved], $preview->resolved());
        self::assertSame([$unknown], $preview->problems());
        self::assertSame([$unknown], new QuickOrderPreview(PasteMode::Add, [$resolved, $unknown])->problems());
    }

    public function testARefusedLineKeepsItsNumberCodeAndStatus(): void
    {
        $line = new QuickOrderLine(3, 'dice', 2, LineStatus::Resolved, [SellableReference::of('product', 'dice')], minimum: 6, maximum: 60, step: 3);

        self::assertEquals(new AppliedLine(3, 'dice', LineOutcome::Refused, LineStatus::Resolved, $line->reference(), asked: 2, minimum: 6, maximum: 60, step: 3), AppliedLine::refused($line));
        self::assertSame(LineStatus::NeedsOptions, AppliedLine::refused($line, LineStatus::NeedsOptions)->status);
    }

    public function testTheMessagesNameWhatIsRefused(): void
    {
        self::assertSame('Why.', QuickOrderRefused::because('Why.')->getMessage());
        self::assertSame('The order C-1 is no longer a cart: nothing is added to it.', QuickOrderRefused::notACart('C-1')->getMessage());
        self::assertSame('The order P-1 is not a past order of this customer.', QuickOrderRefused::notReorderable('P-1')->getMessage());
        self::assertSame('No shopping list abc.', QuickOrderRefused::noSuchList('abc')->getMessage());
        self::assertSame('The shopping list abc was changed meanwhile: read it again.', QuickOrderRefused::changedMeanwhile('abc')->getMessage());
    }
}
