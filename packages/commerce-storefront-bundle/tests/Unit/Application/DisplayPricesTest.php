<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Contract\SmallestQuantity;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Application\Port\UnitPriceResolver;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceStorefrontBundle\Application\DisplayPrices;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DisplayPrices::class)]
final class DisplayPricesTest extends TestCase
{
    private DateTimeImmutable $now;

    #[Override]
    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-30 10:00');
    }

    public function testThePriceIsThatOfTheGreatestOfTheSmallestQuantities(): void
    {
        $prices = $this->prices($this->smallest(4), $this->smallest(null), $this->smallest(6), $this->smallest(2));

        self::assertSame(6, $prices->smallestQuantity($this->dice(), 'web', $this->now, 'schools'));
        self::assertSame(600, $prices->of($this->dice(), 'web', $this->now, 'schools')?->minorUnits);
        self::assertSame(900, $prices->of($this->dice(), 'web', $this->now, 'schools', 9)?->minorUnits);
    }

    public function testWithoutARuleItIsThatOfOneUnit(): void
    {
        foreach ([$this->prices(), $this->prices($this->smallest(null)), $this->prices($this->smallest(0))] as $prices) {
            self::assertSame(1, $prices->smallestQuantity($this->dice(), 'web', $this->now, 'schools'));
            self::assertSame(100, $prices->of($this->dice(), 'web', $this->now, 'schools')?->minorUnits);
        }
    }

    public function testAFailureOfAResolverIsNotHidden(): void
    {
        $failing = self::createStub(UnitPriceResolver::class);
        $failing->method('priceFor')->willThrowException(new RuntimeException('The price list cannot be read.'));

        $this->expectExceptionMessageIsOrContains('The price list cannot be read.');

        new DisplayPrices([$this->sellables()], [$failing])->of($this->dice(), null, $this->now);
    }

    private function dice(): SellableReference
    {
        return SellableReference::of('product', 'DICE');
    }

    /**
     * Prices a dollar for each unit asked, so that a price tells the quantity it was asked for.
     */
    private function prices(SmallestQuantity ...$quantities): DisplayPrices
    {
        $resolver = new class implements UnitPriceResolver {
            #[Override]
            public function priceFor(Sellable $sellable, PricingContext $context): Money
            {
                TestCase::assertSame(['schools', 'web'], [$context->customerGroup, $context->channel]);

                return Money::of(100 * $context->quantity, $sellable->unitPrice->currency);
            }
        };

        return new DisplayPrices([$this->sellables()], [$resolver], $quantities);
    }

    private function smallest(?int $quantity): SmallestQuantity
    {
        return new readonly class($quantity) implements SmallestQuantity {
            public function __construct(private ?int $quantity)
            {
            }

            #[Override]
            public function smallestOf(SellableReference $reference, PricingContext $context): ?int
            {
                TestCase::assertSame(['DICE', 1, 'schools', 'web'], [$reference->id, $context->quantity, $context->customerGroup, $context->channel]);

                return $this->quantity;
            }
        };
    }

    private function sellables(): SellableResolver
    {
        return new class implements SellableResolver {
            #[Override]
            public function supports(string $type): bool
            {
                return 'product' === $type;
            }

            #[Override]
            public function resolve(SellableReference $reference): Sellable
            {
                return Sellable::of($reference, 'Dice', Money::of(50, Currency::of('CAD')), 'goods');
            }
        };
    }
}
