<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Application;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceLogisticsBundle\Application\AnyDeliveryEligibility;
use Phil\CommerceLogisticsBundle\Application\Contract\DeliveryEligibility;
use Phil\CommerceLogisticsBundle\Application\DeliveryOptions;
use Phil\CommerceLogisticsBundle\Domain\Delivery\DeliveryExclusion;
use Phil\CommerceLogisticsBundle\Domain\Delivery\DeliveryKind;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\InMemoryLogistics;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\TypedLineShipping;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * VA05: the envelope is offered for two sheets, withdrawn once a figurine that needs a box joins them, and back once
 * it leaves the cart.
 */
#[CoversClass(DeliveryOptions::class)]
#[CoversClass(AnyDeliveryEligibility::class)]
#[CoversClass(DeliveryExclusion::class)]
final class DeliveryEligibilityTest extends TestCase
{
    private InMemoryLogistics $methods;

    protected function setUp(): void
    {
        $this->methods = new InMemoryLogistics();
        $this->methods->addMethod(DeliveryMethod::of('envelope', 'Enveloppe', DeliveryKind::Shipping, $this->cad(300), priority: 10));
        $this->methods->addMethod(DeliveryMethod::of('parcel', 'Colis', DeliveryKind::Shipping, $this->cad(1_500), priority: 5));
        $this->methods->addMethod(DeliveryMethod::of('pickup', 'Ramassage', DeliveryKind::Pickup, $this->cad(0), pickupLocation: 'mtl'));
        $this->methods->addMethod(DeliveryMethod::of('euro', 'Euro', DeliveryKind::Shipping, Money::of(500, Currency::of('EUR'))));
    }

    public function testAnItemThatNeedsABoxWithdrawsTheEnvelope(): void
    {
        $options = new DeliveryOptions($this->methods, new AnyDeliveryEligibility([$this->boxes(['FIGURINE', 'TOWER'])]));
        $order = $this->order(['SHEET' => 2]);

        self::assertSame(['envelope', 'parcel', 'pickup'], $this->codes($options->for($order)));
        self::assertSame([], $options->exclusions($order));

        $this->add($order, 'product', 'FIGURINE');
        $this->add($order, 'product', 'TOWER');

        self::assertSame(['parcel', 'pickup'], $this->codes($options->for($order)));
        $exclusions = $options->exclusions($order);
        self::assertCount(1, $exclusions);
        self::assertSame(['envelope', ['product:FIGURINE', 'product:TOWER'], ['FIGURINE', 'TOWER']], [$exclusions[0]->method->code, $this->references($exclusions[0]->lines), array_map(static fn (OrderLine $line): string => $line->description, $exclusions[0]->lines)]);

        // A fragile tower also rules out the cheapest parcel: two methods withdrawn, each with its own lines.
        $fragile = new DeliveryOptions($this->methods, new AnyDeliveryEligibility([$this->boxes(['FIGURINE', 'TOWER']), $this->fragile('TOWER')]));
        self::assertSame(['pickup'], $this->codes($fragile->for($order)));
        self::assertSame([['envelope', ['product:FIGURINE', 'product:TOWER']], ['parcel', ['product:TOWER']]], array_map(fn (DeliveryExclusion $exclusion): array => [$exclusion->method->code, $this->references($exclusion->lines)], $fragile->exclusions($order)));

        $order->remove(SellableReference::of('product', 'FIGURINE'));
        self::assertSame([['envelope', ['product:TOWER']]], array_map(fn (DeliveryExclusion $exclusion): array => [$exclusion->method->code, $this->references($exclusion->lines)], $options->exclusions($order)));

        $order->remove(SellableReference::of('product', 'TOWER'));
        self::assertSame(['envelope', 'parcel', 'pickup'], $this->codes($options->for($order)));
    }

    public function testTheChosenMethodNoLongerCountsOnceExcluded(): void
    {
        $options = new DeliveryOptions($this->methods, new AnyDeliveryEligibility([$this->boxes(['FIGURINE'])]));
        $order = $this->order(['SHEET' => 1]);
        $order->chooseDeliveryMethod('envelope');

        self::assertSame('envelope', $options->chosen($order)?->code);

        $this->add($order, 'product', 'FIGURINE');
        self::assertNull($options->chosen($order));
    }

    public function testALineThatDoesNotShipExcludesNothing(): void
    {
        $options = new DeliveryOptions($this->methods, new AnyDeliveryEligibility([$this->boxes(['FIGURINE'])]), new TypedLineShipping(['workshop']));
        $order = $this->order(['SHEET' => 1]);
        $this->add($order, 'workshop', 'FIGURINE');

        self::assertSame(['envelope', 'parcel', 'pickup'], $this->codes($options->for($order)));
        self::assertSame([], $options->exclusions($order));
    }

    public function testWithoutEligibilityEveryServingMethodIsOffered(): void
    {
        $order = $this->order(['FIGURINE' => 1]);

        self::assertSame(['envelope', 'parcel', 'pickup'], $this->codes(new DeliveryOptions($this->methods)->for($order)));
        self::assertFalse(new AnyDeliveryEligibility()->excludes(DeliveryMethod::of('envelope', 'Enveloppe', DeliveryKind::Shipping, $this->cad(300)), $order->lines()[0]));
    }

    /**
     * The first eligibility that excludes ends the search; one that does not leaves the next to answer.
     */
    public function testTheEligibilitiesAreAskedUntilAYes(): void
    {
        $asked = new class implements DeliveryEligibility {
            public int $asked = 0;

            #[Override]
            public function excludes(DeliveryMethod $method, OrderLine $line): bool
            {
                ++$this->asked;

                return false;
            }
        };
        $order = $this->order(['FIGURINE' => 1]);
        $envelope = DeliveryMethod::of('envelope', 'Enveloppe', DeliveryKind::Shipping, $this->cad(300));
        $parcel = DeliveryMethod::of('parcel', 'Colis', DeliveryKind::Shipping, $this->cad(1_500));

        self::assertTrue(new AnyDeliveryEligibility([$asked, $this->boxes(['FIGURINE']), $asked])->excludes($envelope, $order->lines()[0]));
        self::assertSame(1, $asked->asked);
        self::assertFalse(new AnyDeliveryEligibility([$this->boxes(['FIGURINE']), $asked])->excludes($parcel, $order->lines()[0]));
        self::assertSame(2, $asked->asked);
    }

    /**
     * An eligibility that withdraws the envelope from the products that need a box.
     *
     * @param list<string> $boxed
     */
    private function boxes(array $boxed): DeliveryEligibility
    {
        return new readonly class($boxed) implements DeliveryEligibility {
            /**
             * @param list<string> $boxed
             */
            public function __construct(private array $boxed)
            {
            }

            #[Override]
            public function excludes(DeliveryMethod $method, OrderLine $line): bool
            {
                return 'envelope' === $method->code && \in_array($line->reference->id, $this->boxed, true);
            }
        };
    }

    /**
     * An eligibility that withdraws the parcel from a fragile product.
     */
    private function fragile(string $sku): DeliveryEligibility
    {
        return new readonly class($sku) implements DeliveryEligibility {
            public function __construct(private string $sku)
            {
            }

            #[Override]
            public function excludes(DeliveryMethod $method, OrderLine $line): bool
            {
                return 'parcel' === $method->code && $this->sku === $line->reference->id;
            }
        };
    }

    /**
     * @param array<string, int> $products SKU → quantity
     */
    private function order(array $products): Order
    {
        $order = Order::open('1', Currency::of('CAD'));

        foreach ($products as $sku => $quantity) {
            $this->add($order, 'product', $sku, $quantity);
        }

        return $order;
    }

    private function add(Order $order, string $type, string $id, int $quantity = 1): void
    {
        $order->add(Sellable::of(SellableReference::of($type, $id), $id, $this->cad(1_000), 'goods'), $quantity, $this->cad(1_000));
    }

    /**
     * @param list<DeliveryMethod> $methods
     *
     * @return list<string>
     */
    private function codes(array $methods): array
    {
        return array_map(static fn (DeliveryMethod $method): string => $method->code, $methods);
    }

    /**
     * @param list<OrderLine> $lines
     *
     * @return list<string>
     */
    private function references(array $lines): array
    {
        return array_map(static fn (OrderLine $line): string => $line->reference->value(), $lines);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
