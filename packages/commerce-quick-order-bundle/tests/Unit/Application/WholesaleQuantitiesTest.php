<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Application;

use DomainException;
use Override;
use Phil\CommerceBundle\Application\Contract\AllowedQuantities;
use Phil\CommerceBundle\Application\Contract\SmallestQuantity;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\Port\UnitPriceResolver;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\QuantityRange;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Domain\AppliedLine;
use Phil\CommerceQuickOrderBundle\Domain\LineOutcome;
use Phil\CommerceQuickOrderBundle\Domain\LineStatus;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;
use Phil\CommerceQuickOrderBundle\Domain\QuickOrderLine;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Catalogue;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Codes;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Shop;
use Phil\CommerceWholesaleBundle\Application\QuantityRules;
use Phil\CommerceWholesaleBundle\Application\RuleQuantities;
use Phil\CommerceWholesaleBundle\Application\SmallestAllowedQuantity;
use Phil\CommerceWholesaleBundle\Domain\Model\QuantityRule;
use Phil\CommerceWholesaleBundle\Domain\Repository\QuantityRuleRepository;
use Phil\CommerceWholesaleBundle\Infrastructure\Validator\AllowedQuantityValidator;
use Phil\CommerceWholesaleBundle\Infrastructure\Validator\QuantityGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * A quick order in a store that sells by six, through the quantity rules of phil/commerce-wholesale-bundle.
 */
#[CoversClass(QuickOrder::class)]
final class WholesaleQuantitiesTest extends TestCase
{
    private Catalogue $catalogue;

    private QuickOrder $quickOrder;

    private Order $cart;

    private QuantityRules $rules;

    private ValidatorInterface $validator;

    #[Override]
    protected function setUp(): void
    {
        $repository = self::createStub(QuantityRuleRepository::class);
        $repository->method('rulesOf')->willReturnCallback(static fn (string $sku): array => 'DICE' === $sku ? [QuantityRule::of('DICE', null, 6, 60, 6)] : []);
        $this->rules = new QuantityRules($repository);
        $this->validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([AllowedQuantityValidator::class => new AllowedQuantityValidator($this->rules)]))
            ->getValidator();

        $this->catalogue = new Catalogue();
        $this->catalogue->sell('CARDS');
        $this->catalogue->sell('DICE');
        $this->catalogue->sell('MAP');

        $this->quickOrder = $this->quickOrder([new RuleQuantities($this->rules)]);
        $this->cart = Shop::cart();
    }

    public function testALineUnderTheMinimumIsRefusedAndTheOthersGoThrough(): void
    {
        $applied = $this->quickOrder->apply($this->cart, "CARDS;2\nDICE;5\nMAP;1", PasteMode::Add, Shop::at());

        self::assertEquals([
            new AppliedLine(1, 'CARDS', LineOutcome::Added, LineStatus::Resolved, Catalogue::product('CARDS'), 2, 2),
            new AppliedLine(2, 'DICE', LineOutcome::Refused, LineStatus::QuantityRefused, null, null, 5, 6, 60, 6),
            new AppliedLine(3, 'MAP', LineOutcome::Added, LineStatus::Resolved, Catalogue::product('MAP'), 1, 1),
        ], $applied);
        self::assertNull($this->cart->line(Catalogue::product('DICE')));
    }

    public function testThePreviewSaysTheMinimumRefusedOrNot(): void
    {
        $lines = $this->quickOrder->preview($this->cart, "DICE;5\nCARDS;1", PasteMode::Add)->lines;

        self::assertSame([LineStatus::QuantityRefused, 6, 5, null], [$lines[0]->status, $lines[0]->minimum, $lines[0]->quantity, $lines[0]->resulting]);
        self::assertSame([LineStatus::Resolved, null], [$lines[1]->status, $lines[1]->minimum]);

        $allowed = $this->quickOrder->preview($this->cart, 'DICE;6', PasteMode::Add)->lines[0];

        self::assertSame([LineStatus::Resolved, 6, 6], [$allowed->status, $allowed->minimum, $allowed->resulting]);
    }

    /**
     * @return iterable<string, array{int, LineStatus, ?int}>
     */
    public static function quantitiesAgainstTheMaximumAndTheStep(): iterable
    {
        yield 'between two steps' => [8, LineStatus::QuantityRefused, null];
        yield 'above the maximum' => [66, LineStatus::QuantityRefused, null];
        yield 'the maximum' => [60, LineStatus::Resolved, 60];
        yield 'a step' => [12, LineStatus::Resolved, 12];
    }

    #[DataProvider('quantitiesAgainstTheMaximumAndTheStep')]
    public function testThePreviewSaysTheMaximumAndTheStepRefusedOrNot(int $asked, LineStatus $status, ?int $resulting): void
    {
        $lines = $this->quickOrder->preview($this->cart, \sprintf("DICE;%d\nCARDS;1", $asked), PasteMode::Add)->lines;

        self::assertSame([$status, $asked, $resulting, 6, 60, 6], [$lines[0]->status, $lines[0]->quantity, $lines[0]->resulting, $lines[0]->minimum, $lines[0]->maximum, $lines[0]->step]);
        self::assertSame([LineStatus::Resolved, null, null, null], [$lines[1]->status, $lines[1]->minimum, $lines[1]->maximum, $lines[1]->step]);
    }

    #[TestWith([8])]
    #[TestWith([66])]
    public function testALineTheRuleRefusesStopsNoOther(int $asked): void
    {
        $applied = $this->quickOrder->apply($this->cart, \sprintf("CARDS;2\nDICE;%d\nMAP;1", $asked), PasteMode::SetTo, Shop::at());

        self::assertEquals(new AppliedLine(2, 'DICE', LineOutcome::Refused, LineStatus::QuantityRefused, null, null, $asked, 6, 60, 6), $applied[1]);
        self::assertSame([2, null, 1], array_map(fn (string $sku): ?int => $this->cart->line(Catalogue::product($sku))?->quantity, ['CARDS', 'DICE', 'MAP']));
    }

    /**
     * An application whose own resolver refuses quantities, and tells no range: the change finds it out.
     *
     * @return iterable<string, array{int, string}>
     */
    public static function quantitiesNoRangeTells(): iterable
    {
        yield 'between two steps' => [8, 'off_increment'];
        yield 'above the maximum' => [66, 'above_maximum'];
    }

    #[DataProvider('quantitiesNoRangeTells')]
    public function testARuleThatRefusesALineAtTheChangeStopsNoOther(int $asked, string $message): void
    {
        $applied = $this->quickOrder(ranges: [])->apply($this->cart, \sprintf("CARDS;2\nDICE;%d\nMAP;1", $asked), PasteMode::SetTo, Shop::at());

        self::assertEquals(
            new AppliedLine(2, 'DICE', LineOutcome::Refused, LineStatus::QuantityRefused, Catalogue::product('DICE'), null, $asked, 6, messages: ['phil_commerce_wholesale.quantity.'.$message]),
            $applied[1],
        );
        self::assertSame([2, null, 1], array_map(fn (string $sku): ?int => $this->cart->line(Catalogue::product($sku))?->quantity, ['CARDS', 'DICE', 'MAP']));
    }

    public function testEveryRangeHoldsAndTheNarrowestIsShown(): void
    {
        $this->cart->changeCustomerGroup('schools');
        $this->cart->changeChannel('web');

        $contexts = [];
        $allowed = static function (?QuantityRange $range) use (&$contexts): AllowedQuantities {
            $quantities = self::createStub(AllowedQuantities::class);
            $quantities->method('allowedFor')->willReturnCallback(static function (SellableReference $reference, PricingContext $context) use (&$contexts, $range): ?QuantityRange {
                $contexts[] = [$reference->value(), $context->customerGroup, $context->channel];

                return $range;
            });

            return $quantities;
        };
        $quickOrder = new QuickOrder(new Codes(), new OrderModifier([$this->catalogue], [], []), [$this->catalogue], ranges: [
            $allowed(QuantityRange::of(2, 40, 2)),
            $allowed(null),
            $allowed(QuantityRange::of(5, 30, 5)),
            $allowed(QuantityRange::of(4, 50)),
        ]);

        $lines = array_map(fn (int $units): QuickOrderLine => $quickOrder->preview($this->cart, 'MAP;'.$units, PasteMode::Add)->lines[0], [10, 15, 12, 40]);

        self::assertSame([LineStatus::Resolved, LineStatus::QuantityRefused, LineStatus::QuantityRefused, LineStatus::QuantityRefused], array_column($lines, 'status'));
        self::assertSame([5, 30, 5], [$lines[0]->minimum, $lines[0]->maximum, $lines[0]->step]);
        self::assertSame(array_fill(0, 4, ['product:MAP', 'schools', 'web']), \array_slice($contexts, 0, 4));
    }

    public function testTheMostAnOrderMayHoldIsShownWhenItIsLower(): void
    {
        $this->catalogue->limit('DICE', 24);
        $this->catalogue->limit('MAP', 3);

        $lines = $this->quickOrder->preview($this->cart, "DICE;30\nMAP;4\nCARDS;1", PasteMode::Add)->lines;

        self::assertSame([LineStatus::QuantityRefused, 24, 6], [$lines[0]->status, $lines[0]->maximum, $lines[0]->step]);
        self::assertSame([LineStatus::QuantityRefused, 3, null], [$lines[1]->status, $lines[1]->maximum, $lines[1]->step]);

        $this->catalogue->limit('DICE', 90);

        self::assertSame(60, $this->quickOrder->preview($this->cart, 'DICE;6', PasteMode::Add)->lines[0]->maximum);
    }

    public function testAQuantityAlreadyInTheCartIsLeftWhenItsChangeIsRefused(): void
    {
        $this->quickOrder->apply($this->cart, 'DICE;12', PasteMode::SetTo, Shop::at());

        foreach ([5, 8] as $asked) {
            $applied = $this->quickOrder->apply($this->cart, 'DICE;'.$asked, PasteMode::SetTo, Shop::at());

            self::assertSame([LineOutcome::Refused, LineStatus::QuantityRefused, $asked], [$applied[0]->outcome, $applied[0]->status, $applied[0]->asked]);
            self::assertSame(12, $this->cart->line(Catalogue::product('DICE'))?->quantity);
        }
    }

    public function testAScanAListAndAPastOrderAreRefusedAlike(): void
    {
        $list = ShoppingList::create('ana', 'Monthly', Shop::at());
        $list->set(Catalogue::product('DICE'), 5, Shop::at());

        $past = new Shop()->pastOrder('ana', ['DICE' => 5]);

        $applied = [
            $this->quickOrder->scan($this->cart, 'DICE', Shop::at()),
            ...$this->quickOrder->load($list, $this->cart, PasteMode::Add, Shop::at()),
            ...$this->quickOrder->reorder($past, 'ana', $this->cart, PasteMode::Add, Shop::at()),
        ];
        $previewed = [
            ...$this->quickOrder->previewList($list, $this->cart, PasteMode::Add)->lines,
            ...$this->quickOrder->previewReorder($past, 'ana', $this->cart, PasteMode::Add)->lines,
        ];

        self::assertSame([[1, 6], [5, 6], [5, 6]], array_map(static fn (AppliedLine $line): array => [$line->asked, $line->minimum], $applied));

        foreach ([...$applied, ...$previewed] as $line) {
            self::assertSame(LineStatus::QuantityRefused, $line->status);
        }

        self::assertTrue($this->cart->isEmpty());
    }

    public function testTheGreatestMinimumOfTheCartsGroupAndChannelHolds(): void
    {
        $contexts = [];
        $smallest = static function (?int $minimum) use (&$contexts): SmallestQuantity {
            $quantity = self::createStub(SmallestQuantity::class);
            $quantity->method('smallestOf')->willReturnCallback(static function (SellableReference $reference, PricingContext $context) use (&$contexts, $minimum): ?int {
                $contexts[] = [$reference->value(), $context->quantity, $context->customerGroup, $context->channel, $context->at->getTimestamp()];

                return $minimum;
            });

            return $quantity;
        };
        $this->cart->changeCustomerGroup('schools');
        $this->cart->changeChannel('web');

        $quickOrder = new QuickOrder(new Codes(), new OrderModifier([$this->catalogue], [], []), [$this->catalogue], quantities: [$smallest(4), $smallest(null), $smallest(9), $smallest(2)]);

        self::assertSame(9, $quickOrder->apply($this->cart, 'MAP;8', PasteMode::Add, Shop::at())[0]->minimum);
        self::assertSame(array_fill(0, 4, ['product:MAP', 1, 'schools', 'web', Shop::at()->getTimestamp()]), $contexts);
    }

    #[TestWith([1])]
    #[TestWith([0])]
    public function testAMinimumOfOneOrLessAsksForNothing(int $minimum): void
    {
        $quantity = self::createStub(SmallestQuantity::class);
        $quantity->method('smallestOf')->willReturn($minimum);

        $line = new QuickOrder(new Codes(), new OrderModifier([$this->catalogue], [], []), [$this->catalogue], quantities: [$quantity])->preview($this->cart, 'MAP;1', PasteMode::Add)->lines[0];

        self::assertSame([LineStatus::Resolved, 1, null], [$line->status, $line->resulting, $line->minimum]);
    }

    /**
     * @param list<AllowedQuantities> $ranges
     */
    private function quickOrder(array $ranges): QuickOrder
    {
        return new QuickOrder(new Codes(), new OrderModifier([$this->catalogue], [new QuantityGuard($this->validator)], []), [$this->catalogue], quantities: [new SmallestAllowedQuantity($this->rules)], ranges: $ranges);
    }

    public function testAFailureOfAPriceResolverIsNotHidden(): void
    {
        $failing = self::createStub(UnitPriceResolver::class);
        $failing->method('priceFor')->willThrowException(new DomainException('The price list cannot be read.'));

        $this->expectExceptionMessageIs('The price list cannot be read.');

        new QuickOrder(new Codes(), new OrderModifier([$this->catalogue], [$failing], []), [$this->catalogue])->apply($this->cart, 'MAP;1', PasteMode::Add, Shop::at());
    }
}
