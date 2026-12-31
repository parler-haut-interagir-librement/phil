<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Application;

use DomainException;
use Override;
use Phil\CommerceBundle\Application\Contract\SmallestQuantity;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\Port\UnitPriceResolver;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Domain\AppliedLine;
use Phil\CommerceQuickOrderBundle\Domain\LineOutcome;
use Phil\CommerceQuickOrderBundle\Domain\LineStatus;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Catalogue;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Codes;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Shop;
use Phil\CommerceWholesaleBundle\Application\QuantityRules;
use Phil\CommerceWholesaleBundle\Application\SmallestAllowedQuantity;
use Phil\CommerceWholesaleBundle\Domain\Model\QuantityRule;
use Phil\CommerceWholesaleBundle\Domain\Repository\QuantityRuleRepository;
use Phil\CommerceWholesaleBundle\Infrastructure\Validator\AllowedQuantityValidator;
use Phil\CommerceWholesaleBundle\Infrastructure\Validator\QuantityGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

/**
 * A quick order in a store that sells by six, through the quantity rules of phil/commerce-wholesale-bundle.
 */
#[CoversClass(QuickOrder::class)]
final class WholesaleQuantitiesTest extends TestCase
{
    private Catalogue $catalogue;

    private QuickOrder $quickOrder;

    private Order $cart;

    #[Override]
    protected function setUp(): void
    {
        $repository = self::createStub(QuantityRuleRepository::class);
        $repository->method('rulesOf')->willReturnCallback(static fn (string $sku): array => 'DICE' === $sku ? [QuantityRule::of('DICE', null, 6, 60, 6)] : []);
        $rules = new QuantityRules($repository);
        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([AllowedQuantityValidator::class => new AllowedQuantityValidator($rules)]))
            ->getValidator();

        $this->catalogue = new Catalogue();
        $this->catalogue->sell('CARDS');
        $this->catalogue->sell('DICE');
        $this->catalogue->sell('MAP');

        $this->quickOrder = new QuickOrder(new Codes(), new OrderModifier([$this->catalogue], [new QuantityGuard($validator)], []), [$this->catalogue], quantities: [new SmallestAllowedQuantity($rules)]);
        $this->cart = Shop::cart();
    }

    public function testALineUnderTheMinimumIsRefusedAndTheOthersGoThrough(): void
    {
        $applied = $this->quickOrder->apply($this->cart, "CARDS;2\nDICE;5\nMAP;1", PasteMode::Add, Shop::at());

        self::assertEquals([
            new AppliedLine(1, 'CARDS', LineOutcome::Added, LineStatus::Resolved, Catalogue::product('CARDS'), 2, 2),
            new AppliedLine(2, 'DICE', LineOutcome::Refused, LineStatus::QuantityRefused, null, null, 5, 6),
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
     * @return iterable<string, array{int, string}>
     */
    public static function quantitiesTheMinimumLetsThrough(): iterable
    {
        yield 'between two steps' => [8, 'off_increment'];
        yield 'above the maximum' => [66, 'above_maximum'];
    }

    #[DataProvider('quantitiesTheMinimumLetsThrough')]
    public function testARuleThatRefusesALineAtTheChangeStopsNoOther(int $asked, string $message): void
    {
        $applied = $this->quickOrder->apply($this->cart, \sprintf("CARDS;2\nDICE;%d\nMAP;1", $asked), PasteMode::SetTo, Shop::at());

        self::assertEquals(
            new AppliedLine(2, 'DICE', LineOutcome::Refused, LineStatus::QuantityRefused, Catalogue::product('DICE'), null, $asked, 6, ['phil_commerce_wholesale.quantity.'.$message]),
            $applied[1],
        );
        self::assertSame([2, null, 1], array_map(fn (string $sku): ?int => $this->cart->line(Catalogue::product($sku))?->quantity, ['CARDS', 'DICE', 'MAP']));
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

    public function testAFailureOfAPriceResolverIsNotHidden(): void
    {
        $failing = self::createStub(UnitPriceResolver::class);
        $failing->method('priceFor')->willThrowException(new DomainException('The price list cannot be read.'));

        $this->expectExceptionMessageIs('The price list cannot be read.');

        new QuickOrder(new Codes(), new OrderModifier([$this->catalogue], [$failing], []), [$this->catalogue])->apply($this->cart, 'MAP;1', PasteMode::Add, Shop::at());
    }
}
