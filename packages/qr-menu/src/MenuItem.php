<?php

declare(strict_types=1);

namespace Phil\QrMenu;

use Phil\Money\Money;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Exception\UnknownItem;
use Phil\QrMenu\Internal\Rules;

/**
 * A dish, a drink or a product on the menu: its name, its price, what it contains of the declared allergens, the
 * diets it suits, and its variants when it comes in several. The price of an item with variants is the one shown
 * beside its name, such as the price of the smallest size; each variant shows its own.
 */
final readonly class MenuItem
{
    public const int MAX_NAME_LENGTH = 200;

    public const int MAX_DESCRIPTION_LENGTH = 1000;

    public const int MAX_VARIANTS = 50;

    public string $id;

    public string $name;

    public string $description;

    /** @var list<Allergen> each declared once, in the order of `Allergen` */
    public array $allergens;

    /** @var list<Diet> each once, in the order of `Diet` */
    public array $diets;

    /**
     * @param list<Allergen> $allergens
     * @param list<Diet>     $diets
     * @param list<Variant>  $variants
     *
     * @throws InvalidMenu when the id, a text or a price breaks a rule, two variants share an id, there are more than
     *                     50 variants, or a variant is priced in another currency
     */
    public function __construct(
        string $id,
        string $name,
        public Money $price,
        string $description = '',
        array $allergens = [],
        array $diets = [],
        public Availability $availability = Availability::Available,
        public array $variants = [],
    ) {
        $this->id = Rules::id($id, 'an item');
        $this->name = Rules::text($name, \sprintf('the name of the item "%s"', $id), self::MAX_NAME_LENGTH);
        $this->description = Rules::text($description, \sprintf('the description of the item "%s"', $id), self::MAX_DESCRIPTION_LENGTH, true);
        Rules::price($price, \sprintf('the item "%s"', $id));
        $this->allergens = array_values(array_filter(Allergen::cases(), static fn (Allergen $case): bool => \in_array($case, $allergens, true)));
        $this->diets = array_values(array_filter(Diet::cases(), static fn (Diet $case): bool => \in_array($case, $diets, true)));

        if (\count($variants) > self::MAX_VARIANTS) {
            throw InvalidMenu::because(\sprintf('the item "%s" has more than %d variants', $id, self::MAX_VARIANTS));
        }

        $ids = [];

        foreach ($variants as $variant) {
            if (isset($ids[$variant->id])) {
                throw InvalidMenu::because(\sprintf('the item "%s" has two variants "%s"', $id, $variant->id));
            }

            if (!$variant->price->currency->equals($price->currency)) {
                throw InvalidMenu::because(\sprintf('the variant "%s" of the item "%s" is not priced in %s', $variant->id, $id, $price->currency->code));
            }

            $ids[$variant->id] = $variant->id;
        }
    }

    /**
     * Whether the guests see the item: not hidden, and, when it has variants, with one of them not hidden.
     */
    public function isListed(): bool
    {
        return Availability::Hidden !== $this->availability
            && ([] === $this->variants || [] !== $this->listedVariants());
    }

    /**
     * Whether the item cannot be ordered now: sold out itself, or every variant the guests see sold out.
     */
    public function isSoldOut(): bool
    {
        if (Availability::SoldOut === $this->availability) {
            return true;
        }

        foreach ($this->listedVariants() as $variant) {
            if (Availability::Available === $variant->availability) {
                return false;
            }
        }

        return [] !== $this->variants;
    }

    /**
     * @return list<Variant> the variants not hidden, in their order
     */
    public function listedVariants(): array
    {
        return array_values(array_filter($this->variants, static fn (Variant $variant): bool => Availability::Hidden !== $variant->availability));
    }

    /**
     * @throws UnknownItem when the item has no such variant
     */
    public function variant(string $id): Variant
    {
        foreach ($this->variants as $variant) {
            if ($variant->id === $id) {
                return $variant;
            }
        }

        throw new UnknownItem($this->id.'/'.$id);
    }

    /**
     * The item with its own availability changed, or that of one variant when `$variantId` names one.
     *
     * @throws UnknownItem when the item has no such variant
     */
    public function withAvailability(Availability $availability, ?string $variantId = null): self
    {
        if (null === $variantId) {
            return $this->with(availability: $availability);
        }

        $this->variant($variantId);

        return $this->with(variants: array_map(
            static fn (Variant $variant): Variant => $variant->id === $variantId ? $variant->withAvailability($availability) : $variant,
            $this->variants,
        ));
    }

    /**
     * @param list<Variant>|null $variants
     */
    public function with(?Availability $availability = null, ?array $variants = null): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->price,
            $this->description,
            $this->allergens,
            $this->diets,
            $availability ?? $this->availability,
            $variants ?? $this->variants,
        );
    }
}
