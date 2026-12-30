<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture;

use Override;
use Phil\CommerceBundle\Application\Port\SellableAvailability;
use Phil\CommerceBundle\Application\Port\SellableOptions;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\ValueObject\OptionChoice;
use Phil\CommerceBundle\Domain\ValueObject\OptionDefinition;
use Phil\CommerceBundle\Domain\ValueObject\OptionSet;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * Products sold at 10 $ CA each, whose answers a test changes: withdrawn, not orderable through any channel, with a
 * required option, or sold for a few more questions only, as a catalogue changing between a preview and its apply.
 */
final class Catalogue implements SellableResolver, SellableAvailability, SellableOptions
{
    /** @var array<string, string> descriptions by SKU */
    private array $products = [];

    /** @var array<string, true> */
    private array $withheld = [];

    /** @var array<string, true> */
    private array $optioned = [];

    /** @var array<string, int> the units an order holds at most */
    private array $limits = [];

    /** @var array<string, int> */
    private array $resolvesLeft = [];

    /** @var array<string, int> */
    private array $orderableLeft = [];

    public static function product(string $sku): SellableReference
    {
        return SellableReference::of('product', $sku);
    }

    public static function price(): Money
    {
        return Money::of(1_000, Currency::of('CAD'));
    }

    public function limit(string $sku, int $units): void
    {
        $this->limits[$sku] = $units;
    }

    public function sell(string $sku, ?string $description = null): SellableReference
    {
        $this->products[$sku] = $description ?? 'Product '.$sku;

        return self::product($sku);
    }

    public function stopSelling(string $sku): void
    {
        unset($this->products[$sku]);
    }

    public function withhold(string $sku): void
    {
        $this->withheld[$sku] = true;
    }

    public function requireOptions(string $sku): void
    {
        $this->optioned[$sku] = true;
    }

    public function resolvesOnly(string $sku, int $times): void
    {
        $this->resolvesLeft[$sku] = $times;
    }

    public function orderableOnly(string $sku, int $times): void
    {
        $this->orderableLeft[$sku] = $times;
    }

    #[Override]
    public function supports(string $type): bool
    {
        return 'product' === $type;
    }

    #[Override]
    public function resolve(SellableReference $reference): ?Sellable
    {
        $description = $this->products[$reference->id] ?? null;

        if (null === $description || !$this->spend($this->resolvesLeft, $reference->id)) {
            return null;
        }

        $sellable = Sellable::of($reference, $description, self::price(), 'goods');

        return isset($this->limits[$reference->id]) ? $sellable->withMaxQuantity($this->limits[$reference->id]) : $sellable;
    }

    #[Override]
    public function offerThrough(SellableReference $reference, ?string $channel): Offer
    {
        $orderable = !isset($this->withheld[$reference->id]) && $this->spend($this->orderableLeft, $reference->id);

        return Offer::of(Visibility::Listed, $orderable);
    }

    #[Override]
    public function optionsOf(SellableReference $reference, Currency $currency): OptionSet
    {
        return isset($this->optioned[$reference->id])
            ? OptionSet::of(OptionDefinition::choice('size', 'Size', [OptionChoice::of('m', 'Medium')], required: true))
            : OptionSet::none();
    }

    /**
     * @param array<string, int> $left
     */
    private function spend(array &$left, string $sku): bool
    {
        if (!isset($left[$sku])) {
            return true;
        }

        return $left[$sku]-- > 0;
    }
}
