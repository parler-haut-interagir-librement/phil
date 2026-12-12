<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use Phil\CommerceBundle\Application\ManualDiscountProcessor;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommercePosBundle\Application\DiscountLabels;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\ValueObject\DiscountLabel;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A label stuck on a damaged box: the scanner reads it and the discount it stands for applies.
 */
#[CoversClass(DiscountLabels::class)]
#[CoversClass(DiscountLabel::class)]
#[CoversClass(PosRefused::class)]
final class DiscountLabelsTest extends TestCase
{
    private Till $till;

    private DiscountLabels $labels;

    protected function setUp(): void
    {
        $this->till = new Till([new ManualDiscountProcessor()]);
        $this->labels = new DiscountLabels($this->till->modifier, [
            DiscountLabel::share('DMG-20', 2_000, 'Boîte abîmée'),
            DiscountLabel::amount('LAST-5', 500, 'Dernier exemplaire'),
        ]);
    }

    public function testALabelReadOnAnItemTakesItsShareOffThatLine(): void
    {
        $order = $this->till->cart(['GAME' => 1, 'TEA' => 1]);
        $game = SellableReference::of('product', 'GAME');

        // A keyboard scanner ends the code with Enter.
        $label = $this->labels->apply($order, "DMG-20\r\n", 'ada', $game);

        self::assertSame('DMG-20', $label?->code);
        self::assertSame([[$game->value(), 'Boîte abîmée', -840]], $this->promotions($order));
        self::assertSame(4_200 + 499 - 840, $order->total()->minorUnits);
        $granted = $order->manualDiscounts()[0];
        self::assertSame(['ada', 2_000, null, 'label-'.hash('xxh3', "DMG-20\0product:GAME")], [$granted->grantedBy, $granted->basisPoints, $granted->amount, $granted->key]);
    }

    public function testALabelReadWithoutAnItemTakesItsAmountOffTheWholeCart(): void
    {
        $order = $this->till->cart(['GAME' => 1]);

        $this->labels->apply($order, 'LAST-5', 'ada');

        self::assertSame(3_700, $order->total()->minorUnits);
        self::assertSame(['CAD', 'label-'.hash('xxh3', "LAST-5\0")], [$order->manualDiscounts()[0]->amount?->currency->code, $order->manualDiscounts()[0]->key]);
    }

    public function testACodeThatIsNoLabelAppliesNothing(): void
    {
        $order = $this->till->cart(['GAME' => 1]);

        self::assertNull($this->labels->apply($order, '0123456789012', 'ada'));
        self::assertNull($this->labels->read('dmg-20'));
        self::assertSame([], $order->manualDiscounts());
        self::assertSame(500, $this->labels->read(' LAST-5 ')?->amount);
    }

    public function testTheSameLabelReadTwiceOnALineIsRefusedButAppliesToAnother(): void
    {
        $order = $this->till->cart(['GAME' => 1, 'TEA' => 1]);
        $this->labels->apply($order, 'DMG-20', 'ada', SellableReference::of('product', 'GAME'));
        $this->labels->apply($order, 'DMG-20', 'ada', SellableReference::of('product', 'TEA'));

        $this->expectExceptionObject(PosRefused::labelAlreadyApplied('DMG-20', 'A-1'));
        $this->labels->apply($order, 'DMG-20', 'bob', SellableReference::of('product', 'GAME'));
    }

    /**
     * @return iterable<string, array{callable(): DiscountLabel, string}>
     */
    public static function refusedLabels(): iterable
    {
        yield 'no code' => [static fn (): DiscountLabel => DiscountLabel::share('', 100, 'Abîmé'), '"" is not the code of a discount label: 1 to 48 visible ASCII characters.'];
        yield 'a space in the code' => [static fn (): DiscountLabel => DiscountLabel::share('DMG 20', 100, 'Abîmé'), '"DMG 20" is not the code of a discount label: 1 to 48 visible ASCII characters.'];
        yield 'a code of 49 characters' => [static fn (): DiscountLabel => DiscountLabel::amount(str_repeat('A', 49), 1, 'Abîmé'), \sprintf('"%s" is not the code of a discount label: 1 to 48 visible ASCII characters.', str_repeat('A', 49))];
        yield 'no amount' => [static fn (): DiscountLabel => DiscountLabel::amount('A', 0, 'Abîmé'), 'The discount label A takes a positive amount off.'];
        yield 'no share' => [static fn (): DiscountLabel => DiscountLabel::share('A', 0, 'Abîmé'), 'The discount label A takes 1 to 10000 basis points off.'];
        yield 'more than all' => [static fn (): DiscountLabel => DiscountLabel::share('A', 10_001, 'Abîmé'), 'The discount label A takes 1 to 10000 basis points off.'];
        yield 'a blank reason' => [static fn (): DiscountLabel => DiscountLabel::share('A', 100, ' '), 'A discount label has a reason: 1 to 255 characters on one line.'];
        yield 'a code and a line feed' => [static fn (): DiscountLabel => DiscountLabel::share("A\n", 100, 'Abîmé'), "\"A\n\" is not the code of a discount label: 1 to 48 visible ASCII characters."];
        yield 'a reason and a line feed' => [static fn (): DiscountLabel => DiscountLabel::share('A', 100, "Abîmé\n"), 'A discount label has a reason: 1 to 255 characters on one line.'];
        yield 'a reason and a control of Unicode' => [static fn (): DiscountLabel => DiscountLabel::share('A', 100, "Abî\u{85}mé"), 'A discount label has a reason: 1 to 255 characters on one line.'];
        yield 'a reason on two lines' => [static fn (): DiscountLabel => DiscountLabel::share('A', 100, "Boîte\nabîmée"), 'A discount label has a reason: 1 to 255 characters on one line.'];
        yield 'a reason of 256 characters' => [static fn (): DiscountLabel => DiscountLabel::amount('A', 1, str_repeat('é', 256)), 'A discount label has a reason: 1 to 255 characters on one line.'];
    }

    /**
     * @param callable(): DiscountLabel $declare
     */
    #[DataProvider('refusedLabels')]
    public function testALabelIsDeclaredWithACodeADiscountAndAReason(callable $declare, string $message): void
    {
        $this->expectExceptionObject(InvalidValue::because($message));

        $declare();
    }

    public function testTheBoundsOfALabelAreKept(): void
    {
        $whole = DiscountLabel::share(str_repeat('~', 48), 10_000, str_repeat('é', 255));
        $least = DiscountLabel::share('!', 1, 'x');

        self::assertSame([10_000, 1, 1], [$whole->basisPoints, $least->basisPoints, DiscountLabel::amount('A', 1, 'x')->amount]);
        self::assertSame('Échange', DiscountLabel::share('A', 1, 'Échange')->reason);
    }

    /**
     * @return list<array{string, string, int}>
     */
    private function promotions(Order $order): array
    {
        return array_map(static fn (Adjustment $promotion): array => [(string) $promotion->line?->value(), $promotion->label, $promotion->amount->minorUnits], $order->adjustments(AdjustmentType::Promotion));
    }
}
