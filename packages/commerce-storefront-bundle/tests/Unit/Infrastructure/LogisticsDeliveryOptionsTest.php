<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceLogisticsBundle\Application\DeliveryOptions;
use Phil\CommerceLogisticsBundle\Domain\Delivery\DeliveryKind;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;
use Phil\CommerceLogisticsBundle\Domain\Repository\DeliveryMethodRepository;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\DeliveryOption;
use Phil\CommerceStorefrontBundle\Infrastructure\Logistics\LogisticsDeliveryOptions;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The delivery methods of the logistics module as the options of checkout: only those serving the order, in the
 * module's order, each with its code, its label and what it costs that order rather than its list price.
 */
#[CoversClass(LogisticsDeliveryOptions::class)]
final class LogisticsDeliveryOptionsTest extends TestCase
{
    public function testTheMethodsServingTheOrderBecomeItsOptionsWithTheirCost(): void
    {
        $source = new LogisticsDeliveryOptions(new DeliveryOptions($this->methods(
            // Free from nothing: what it costs the order is 0, not its price of 12.00.
            DeliveryMethod::of('pickup', 'Pickup at the shop', DeliveryKind::Pickup, $this->cad(1_200), $this->cad(0), pickupLocation: 'shop'),
            DeliveryMethod::of('regional', 'Regional courier', DeliveryKind::LocalDelivery, $this->cad(900), zones: ['QC']),
            DeliveryMethod::of('euro', 'Euro post', DeliveryKind::Shipping, Money::of(500, Currency::of('EUR'))),
            DeliveryMethod::of('post', 'Post', DeliveryKind::Shipping, $this->cad(1_500)),
        )));

        $options = $source->for(Order::open('W-1', Currency::of('CAD')));

        self::assertSame([['pickup', 'Pickup at the shop', 0, 'CAD'], ['post', 'Post', 1_500, 'CAD']], array_map(
            static fn (DeliveryOption $option): array => [$option->code, $option->label, $option->cost->minorUnits, $option->cost->currency->code],
            $options,
        ));
        self::assertSame([0, 1], array_keys($options));
    }

    public function testAnOrderNoMethodServesHasNoOption(): void
    {
        $source = new LogisticsDeliveryOptions(new DeliveryOptions($this->methods(
            DeliveryMethod::of('euro', 'Euro post', DeliveryKind::Shipping, Money::of(500, Currency::of('EUR'))),
        )));

        self::assertSame([], $source->for(Order::open('W-2', Currency::of('CAD'))));
        self::assertSame([], new LogisticsDeliveryOptions(new DeliveryOptions($this->methods()))->for(Order::open('W-3', Currency::of('CAD'))));
    }

    private function methods(DeliveryMethod ...$methods): DeliveryMethodRepository
    {
        return new readonly class(array_values($methods)) implements DeliveryMethodRepository {
            /**
             * @param list<DeliveryMethod> $methods
             */
            public function __construct(private array $methods)
            {
            }

            #[Override]
            public function findMethod(string $code): ?DeliveryMethod
            {
                return array_find($this->methods, static fn (DeliveryMethod $method): bool => $method->code === $code);
            }

            #[Override]
            public function activeMethods(): array
            {
                return $this->methods;
            }

            #[Override]
            public function addMethod(DeliveryMethod $method): void
            {
            }
        };
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
