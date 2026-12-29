<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\ValueObject\AmountRange;
use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;
use Phil\CommerceCatalogBundle\Domain\Product\AxisValues;
use Phil\CommerceCatalogBundle\Domain\Product\InheritedField;
use Phil\CommerceCatalogBundle\Domain\Product\ProductCodeKind;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductCode;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductComponent;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\CommerceCatalogBundle\Domain\ValueObject\SafetyInformation;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Successor;
use Phil\Ddd\Exception\InvalidValue;
use Phil\DoctrineBehaviours\Contract\Translatable;
use Phil\LocaleDimensions\Locale;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * A product of the catalogue, named by its SKU: what it is, its base price, its tax category, and its attributes —
 * colour, size, format, as the application names them.
 *
 * The base price is the one a line takes when no price book gives another. A product is withdrawn rather than
 * deleted, so that the orders and receipts that name it keep their meaning; a withdrawn product is not sold.
 *
 * - A **family** names the axes its variants differ by — colour, size —, and is chosen through them: it is not sold
 *   itself. A **variant** is a product of its own, with its SKU, price and stock, that gives each axis of its family
 *   one value.
 * - A family on **two levels** gives its first axes to **sub-families** — one per colour, holding what the colour
 *   shares —, and the others to the variants of each sub-family. A sub-family is not sold either.
 * - A variant or a sub-family **inherits** its name, price, tax category, channels and serial numbers from the
 *   product above it, field by field, until it keeps its own (`InheritedField`); its attributes add to those above it.
 * - The axes are its **options**, which give each variant its SKU; its **properties** are the attributes its variants
 *   share and a buyer filters by — never an axis.
 * - Its **type** names the custom fields its attributes follow, through `Application\Contract\ProductTypes`.
 * - A **composite** product is made of others, each with a number of units: it is sold as one product, on one line,
 *   at its own price and in its own tax category, the whole of it taxed together.
 *
 * Its name is the one of its own text; its translations, one per locale, live on `ProductTranslation`.
 *
 * Its **price rules**:
 *
 * - **Pay what you want**: the buyer chooses the price, from the base price — the minimum — up to a maximum, its
 *   own or the site's default, with an optional suggested price shown first.
 * - **Community copies**: other buyers fund copies at a copy price, which people who cannot pay claim.
 *
 * A physical product may be tracked by **serial numbers**, which the stock of the logistics module holds.
 *
 * Its **suggested retail price** is the one its maker or distributor suggests: kept beside the base price, it never
 * prices a line, and is never struck through as a price the shop charged.
 *
 * Its **reference price** is the last price the shop actually charged before the base price, with the period it
 * charged it: what a struck price compares the price shown with (`StruckPrices`).
 *
 * Its **offer** says what the channels that sell it offer of it: listed, reached by its direct link only, or hidden;
 * orderable or not — announced, sold out for good —; its price shown or not. A channel outside its selection, or a
 * withdrawn product, hides it.
 *
 * Its sale may be **reserved** to an audience — customer groups, named customers —: `ProductAccess` hides it from
 * anyone else, or shows it without letting them order it when the audience is announced. Withdrawn for good, it names
 * its **successor**, where its former page sends.
 *
 * Besides its SKU, it is known by its trade **codes** — one EAN, UPC and ISBN at most, checked by `phil/barcode` —,
 * and shows the **safety information** the European Union asks of a product sold at a distance (GPSR).
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_catalog_product')]
#[ORM\Index(columns: ['active'])]
#[ORM\Index(columns: ['family'])]
final class Product implements Translatable
{
    /** The axes of a family, at most. */
    public const int MAX_AXES = AxisValues::MAX_AXES;

    /** The parts of a composite product, at most. */
    public const int MAX_COMPONENTS = 50;

    /** The properties of a product, at most. */
    public const int MAX_PROPERTIES = 50;

    public Money $price {
        get => Money::of($this->priceMinorUnits, Currency::of($this->currencyCode));
    }

    #[ORM\Column(name: 'price', type: 'bigint')]
    private int $priceMinorUnits;

    #[ORM\Column(name: 'currency', length: 3, options: ['fixed' => true])]
    private string $currencyCode;

    /** @var array<string, string> */
    #[ORM\Column(name: 'attributes', type: 'json')]
    private array $attributes = [];

    #[ORM\Column(name: 'active')]
    private bool $active = true;

    #[ORM\Column(name: 'visibility', length: 16, enumType: Visibility::class, options: ['default' => 'listed'])]
    private Visibility $visibility = Visibility::Listed;

    #[ORM\Column(name: 'orderable', options: ['default' => true])]
    private bool $orderable = true;

    #[ORM\Column(name: 'price_shown', options: ['default' => true])]
    private bool $priceShown = true;

    /** @var list<string> the channels that sell it; every channel when empty */
    #[ORM\Column(name: 'channels', type: 'json')]
    private array $channels = [];

    /** The SKU of the family of a variant. */
    #[ORM\Column(name: 'family', length: 64, nullable: true)]
    private ?string $family = null;

    /** @var list<string> the axes a family's variants differ by */
    #[ORM\Column(name: 'axes', type: 'json')]
    private array $axes = [];

    /** @var array<string, string> axis → value, for a variant */
    #[ORM\Column(name: 'options', type: 'json')]
    private array $options = [];

    /** @var list<string>|null the axes a two-level family gives its sub-families, the first of its axes */
    #[ORM\Column(name: 'first_level', type: 'json', nullable: true)]
    private ?array $firstLevel = null;

    #[ORM\Column(name: 'sub_family', options: ['default' => false])]
    private bool $subFamily = false;

    /** The SKU of the sub-family of a variant, in a family on two levels. */
    #[ORM\Column(name: 'parent_sku', length: 64, nullable: true)]
    private ?string $parentSku = null;

    /**
     * @var list<string>|null the inherited fields it keeps its own; `null` for a variant stored before inheritance went
     *                        field by field, which kept the name and price it was created with
     */
    #[ORM\Column(name: 'own_fields', type: 'json', nullable: true)]
    private ?array $ownFields = null;

    /** @var list<string>|null the attributes its variants share and a buyer filters by */
    #[ORM\Column(name: 'properties', type: 'json', nullable: true)]
    private ?array $properties = null;

    #[ORM\Column(name: 'product_type', length: 64, nullable: true)]
    private ?string $type = null;

    /** @var list<array{sku: string, quantity: int}> */
    #[ORM\Column(name: 'components', type: 'json')]
    private array $components = [];

    /** Whether each unit sold carries a serial number. */
    #[ORM\Column(name: 'serial_numbers')]
    private bool $serialNumbers = false;

    /** Whether the buyer chooses the price, from the base price up. */
    #[ORM\Column(name: 'pay_what_you_want')]
    private bool $payWhatYouWant = false;

    /** The price shown first when the buyer chooses it, in minor units. */
    #[ORM\Column(name: 'suggested_price', type: 'bigint', nullable: true)]
    private ?int $suggestedPrice = null;

    /** The highest price a buyer may choose, in minor units. */
    #[ORM\Column(name: 'maximum_price', type: 'bigint', nullable: true)]
    private ?int $maximumPrice = null;

    /** The price of a community copy, in minor units; none when the product offers none. */
    #[ORM\Column(name: 'community_copy_price', type: 'bigint', nullable: true)]
    private ?int $communityCopyPrice = null;

    /** The retail price its maker or distributor suggests, in minor units; none when no one suggests one. */
    #[ORM\Column(name: 'suggested_retail_price', type: 'bigint', nullable: true)]
    private ?int $suggestedRetailPrice = null;

    /** Since when the base price is charged; `null` when unknown, and no reference price is recorded from it. */
    #[ORM\Column(name: 'priced_since', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $pricedSince = null;

    /** The last price the shop actually charged before the base price, in minor units. */
    #[ORM\Column(name: 'reference_price', type: 'bigint', nullable: true)]
    private ?int $referencePrice = null;

    #[ORM\Column(name: 'reference_charged_from', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $referenceChargedFrom = null;

    #[ORM\Column(name: 'reference_charged_until', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $referenceChargedUntil = null;

    /**
     * The people its sale is reserved to, as `Audience::toArray()` writes them; `null` for a sale open to all.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'audience', type: 'json', nullable: true)]
    private ?array $audience = null;

    /** Where its page sends once withdrawn for good, as `Successor::toString()` writes it. */
    #[ORM\Column(name: 'successor', length: 300, nullable: true)]
    private ?string $successor = null;

    /**
     * Its EAN, UPC and ISBN, by kind, as `ProductCode::$text` writes them.
     *
     * @var array<string, string>|null
     */
    #[ORM\Column(name: 'codes', type: 'json', nullable: true)]
    private ?array $codes = null;

    /**
     * What the General Product Safety Regulation asks it to show, as `SafetyInformation::toArray()` writes it.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'safety', type: 'json', nullable: true)]
    private ?array $safety = null;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'sku', length: 64)]
        public readonly string $sku,
        #[ORM\Column(name: 'kind', length: 16, enumType: ProductKind::class)]
        public readonly ProductKind $kind,
        #[ORM\Column(name: 'name', length: 255)]
        private string $name,
        Money $price,
        #[ORM\Column(name: 'tax_category', length: 64)]
        private string $taxCategory,
    ) {
        $this->priceMinorUnits = $price->minorUnits;
        $this->currencyCode = $price->currency->code;
    }

    /**
     * @param DateTimeImmutable|null $pricedSince since when the price is charged, from which the next reprice dates
     *                                            the reference price
     */
    public static function create(string $sku, ProductKind $kind, string $name, Money $price, string $taxCategory, ?DateTimeImmutable $pricedSince = null): self
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $sku)) {
            throw InvalidValue::because(\sprintf('"%s" is not a SKU: up to 64 letters, digits, ".", "_" or "-", starting with a letter or digit.', $sku));
        }

        $product = new self($sku, $kind, self::checkedName($name), self::checkedPrice($sku, $price), self::checkedCategory($taxCategory));
        $product->pricedSince = $pricedSince;

        return $product;
    }

    /**
     * A variant of a family: its kind is the family's; its name, price, tax category, channels and serial numbers are
     * inherited from the product above it — its sub-family in a family on two levels, the family otherwise —, the name
     * and the price unless given. Each axis of the family takes one value, and no other option is given.
     *
     * @param array<string, string> $options axis → value
     */
    public static function variant(self $family, string $sku, array $options, ?Money $price = null, ?string $name = null, ?self $subFamily = null): self
    {
        if (!$family->isFamily()) {
            throw InvalidValue::because(\sprintf('The product %s names no axes: it has no variants.', $family->sku));
        }

        $values = AxisValues::checked($family->sku, $family->axes, $options);

        if ($family->hasTwoLevels()) {
            $firstLevel = array_intersect_key($values, array_flip($family->firstLevelAxes()));

            // MySQL reorders the keys of a JSON object: the options are compared whatever their order.
            if (!$subFamily instanceof self || !$subFamily->subFamily || $subFamily->family !== $family->sku || \count($subFamily->options) !== \count($firstLevel) || [] !== array_diff_assoc($firstLevel, $subFamily->options)) {
                throw InvalidValue::because(\sprintf('A variant of %s, a family on two levels, belongs to the sub-family of its values %s.', $family->sku, implode(' / ', $firstLevel)));
            }
        } elseif ($subFamily instanceof self) {
            throw InvalidValue::because(\sprintf('The family %s has one level: its variants belong to no sub-family.', $family->sku));
        }

        $variant = self::below($family, $subFamily ?? $family, $sku, $values, $price, $name);
        $variant->parentSku = $subFamily?->sku;

        return $variant;
    }

    /**
     * A sub-family of a family on two levels: the values of its first level — a colour —, holding what they share for
     * the variants below it. It inherits from the family as a variant does, and is chosen through its variants.
     *
     * @param array<string, string> $options first-level axis → value
     */
    public static function subFamily(self $family, string $sku, array $options, ?Money $price = null, ?string $name = null): self
    {
        if (!$family->hasTwoLevels()) {
            throw InvalidValue::because(\sprintf('The family %s has one level: it has no sub-families.', $family->sku));
        }

        $subFamily = self::below($family, $family, $sku, AxisValues::checked($family->sku, $family->firstLevelAxes(), $options), $price, $name);
        $subFamily->subFamily = true;

        return $subFamily;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function taxCategory(): string
    {
        return $this->taxCategory;
    }

    /**
     * @return array<string, string> attribute → value, by attribute
     */
    public function attributes(): array
    {
        return $this->attributes;
    }

    public function attribute(string $name): ?string
    {
        return $this->attributes[$name] ?? null;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function rename(string $name): void
    {
        $this->name = self::checkedName($name);
    }

    /**
     * A new base price, in the product's currency, for the lines priced from now on; when the buyer chooses the price,
     * it stays the minimum, not above the suggested price nor the maximum.
     *
     * Dated, it records the price it replaces as the reference price, charged from the moment the product was priced
     * at it until `$at`; the same price, dated, only dates the price when its start was unknown. Undated, the start of
     * the new price is unknown, and the reference price already recorded stays.
     */
    public function reprice(Money $price, ?DateTimeImmutable $at = null): void
    {
        if (!$price->currency->equals($this->price->currency)) {
            throw CatalogRefused::currency(\sprintf('The product %s', $this->sku), $this->currencyCode, $price->currency->code);
        }

        $price = self::checkedPrice($this->sku, $price);

        if ($price->minorUnits > ($this->suggestedPrice ?? $this->maximumPrice ?? \PHP_INT_MAX)) {
            throw InvalidValue::because(\sprintf('The product %s is paid from its base price up: its base price stays below its suggested price and its maximum.', $this->sku));
        }

        if ($at instanceof DateTimeImmutable && $this->pricedSince instanceof DateTimeImmutable && $at < $this->pricedSince) {
            throw InvalidValue::because(\sprintf('The product %s is priced at its base price since %s: a new price starts after.', $this->sku, $this->pricedSince->format(\DATE_ATOM)));
        }

        if ($price->minorUnits === $this->priceMinorUnits) {
            $this->pricedSince ??= $at;

            return;
        }

        // A price charged for no time at all, or for nothing, is no reference: the one recorded before stays.
        if ($at instanceof DateTimeImmutable && $this->pricedSince instanceof DateTimeImmutable && $at > $this->pricedSince && $this->priceMinorUnits > 0) {
            $this->referencePrice = $this->priceMinorUnits;
            $this->referenceChargedFrom = $this->pricedSince;
            $this->referenceChargedUntil = $at;
        }

        $this->priceMinorUnits = $price->minorUnits;
        $this->pricedSince = $at;
    }

    /**
     * Since when the base price is charged; `null` when unknown.
     */
    public function pricedSince(): ?DateTimeImmutable
    {
        return $this->pricedSince;
    }

    /**
     * The last price the shop actually charged before the base price, and when; recorded by a dated reprice, or kept
     * from the shop's own records.
     */
    public function referencePrice(): ?ReferencePrice
    {
        if (null === $this->referencePrice || !$this->referenceChargedFrom instanceof DateTimeImmutable || !$this->referenceChargedUntil instanceof DateTimeImmutable) {
            return null;
        }

        return ReferencePrice::of(Money::of($this->referencePrice, $this->price->currency), $this->referenceChargedFrom, $this->referenceChargedUntil);
    }

    /**
     * Keeps a price the shop actually charged, from its own records — its sales, its price history —, in the product's
     * currency; `null` forgets it. A price nobody paid, such as a suggested retail price, is not one.
     */
    public function recordReferencePrice(?ReferencePrice $reference): void
    {
        if ($reference instanceof ReferencePrice && !$reference->price->currency->equals($this->price->currency)) {
            throw CatalogRefused::currency(\sprintf('The product %s', $this->sku), $this->currencyCode, $reference->price->currency->code);
        }

        $this->referencePrice = $reference?->price->minorUnits;
        $this->referenceChargedFrom = $reference?->chargedFrom;
        $this->referenceChargedUntil = $reference?->chargedUntil;
    }

    /**
     * The base price as a reference price, charged from the moment the product was priced at it until a reduction
     * started; `null` when that start is unknown or not before the reduction.
     */
    public function basePriceUntil(DateTimeImmutable $reducedSince): ?ReferencePrice
    {
        return ReferencePrice::baseUntil($this->price, $this->pricedSince, $reducedSince);
    }

    public function classify(string $taxCategory): void
    {
        $this->taxCategory = self::checkedCategory($taxCategory);
    }

    /**
     * Sets an attribute; a value of `null` removes it.
     */
    public function describe(string $attribute, ?string $value): void
    {
        $this->checkAttributeName($attribute);

        if (null === $value) {
            unset($this->attributes[$attribute]);

            return;
        }

        if (\in_array($attribute, $this->axes, true) || \array_key_exists($attribute, $this->options)) {
            throw InvalidValue::because(\sprintf('%s is an axis of %s: its variants give it their values as options, not as an attribute.', $attribute, $this->sku));
        }

        if ('' === trim($value) || mb_strlen($value) > 255) {
            throw InvalidValue::because(\sprintf('The attribute %s of %s holds 1 to 255 characters, not blank.', $attribute, $this->sku));
        }

        $this->attributes[$attribute] = $value;
        ksort($this->attributes);
    }

    /**
     * @return list<string> the channels that sell it; every channel when empty
     */
    public function channels(): array
    {
        return $this->channels;
    }

    /**
     * The channels that sell it, by their codes; an empty list sells it through every channel.
     *
     * @param list<string> $channels
     */
    public function sellThrough(array $channels): void
    {
        foreach ($channels as $channel) {
            if (1 !== preg_match('/^[\x21-\x7E]{1,64}$/D', $channel)) {
                throw InvalidValue::because(\sprintf('"%s" is not a channel: 1 to 64 visible ASCII characters.', $channel));
            }
        }

        $this->channels = array_values(array_unique($channels));
    }

    /**
     * Whether the channel sells it; an order without a channel is sold only what every channel sells.
     */
    public function isSoldThrough(?string $channel): bool
    {
        return [] === $this->channels || \in_array($channel, $this->channels, true);
    }

    /**
     * What the channels that sell it offer of it; listed, orderable and priced for a new product.
     */
    public function offer(): Offer
    {
        return Offer::of($this->visibility, $this->orderable, $this->priceShown);
    }

    /**
     * Lists it, leaves it to its direct link or hides it, orderable or not, its price shown or not, in every channel
     * that sells it.
     */
    public function changeOffer(Offer $offer): void
    {
        $this->visibility = $offer->visibility;
        $this->orderable = $offer->orderable;
        $this->priceShown = $offer->priceShown;
    }

    /**
     * What the channel offers of it: hidden when withdrawn or outside the channel's selection, its own offer otherwise.
     * A variant is also restricted by its family, which `ProductAvailability` reads.
     */
    public function offerThrough(?string $channel): Offer
    {
        return $this->active && $this->isSoldThrough($channel) ? $this->offer() : Offer::hidden();
    }

    /**
     * Makes the product a family whose variants differ by these axes, in the order a buyer chooses them. A first level
     * makes it a family on two levels: its first axes go to its sub-families, the others to their variants.
     *
     * @param list<string> $axes
     * @param list<string> $firstLevel the first axes, leaving one at least to the second level; none for one level
     */
    public function defineAxes(array $axes, array $firstLevel = []): void
    {
        if (null !== $this->family || [] !== $this->components) {
            throw InvalidValue::because(\sprintf('The product %s is a variant or a composite: it names no axes.', $this->sku));
        }

        [$axes, $firstLevel] = AxisValues::levels($this->sku, $axes, $firstLevel);
        $both = array_intersect($axes, $this->properties());

        if ([] !== $both) {
            throw InvalidValue::because($this->optionNotProperty(implode(', ', $both), $this->sku));
        }

        $this->axes = $axes;
        $this->firstLevel = [] === $firstLevel ? null : $firstLevel;
    }

    /**
     * @return list<string> the axes a family on two levels gives its sub-families; none for one level
     */
    public function firstLevelAxes(): array
    {
        return $this->firstLevel ?? [];
    }

    public function hasTwoLevels(): bool
    {
        return null !== $this->firstLevel;
    }

    /**
     * Whether it is the first level of a family on two levels, chosen through its variants and never sold itself.
     */
    public function isSubFamily(): bool
    {
        return $this->subFamily;
    }

    /**
     * Whether a buyer chooses it through its variants rather than buying it: a family or a sub-family.
     */
    public function isChosenThroughVariants(): bool
    {
        return $this->isFamily() || $this->subFamily;
    }

    /**
     * The SKU of the product it inherits from: its sub-family for a variant of a family on two levels, its family for
     * another variant or a sub-family; none for a product of its own.
     */
    public function parentSku(): ?string
    {
        return $this->parentSku ?? $this->family;
    }

    /**
     * The SKU of the sub-family of a variant of a family on two levels.
     */
    public function subFamilySku(): ?string
    {
        return $this->parentSku;
    }

    /**
     * @return list<InheritedField> the inherited fields it keeps its own, rather than taking them from its parent
     */
    public function ownFields(): array
    {
        if (null === $this->family) {
            return [];
        }

        return array_map(InheritedField::from(...), $this->ownFields ?? [InheritedField::Name->value, InheritedField::Price->value]);
    }

    /**
     * Whether it takes this field from its parent: a variant or a sub-family that has not kept its own.
     */
    public function inherits(InheritedField $field): bool
    {
        return null !== $this->family && !\in_array($field, $this->ownFields(), true);
    }

    /**
     * Keeps its own value of the field: `takeFrom()` leaves it alone until `inherit()`.
     */
    public function keepOwn(InheritedField $field): void
    {
        $this->changeOwnFields($field, true);
    }

    /**
     * Takes the field from its parent again, at the next `takeFrom()`.
     */
    public function inherit(InheritedField $field): void
    {
        $this->changeOwnFields($field, false);
    }

    /**
     * Copies the fields it inherits from its parent; its own ones stay. A price is inherited with the moment it was set
     * and its reference price, so that a struck price reads as its parent's.
     *
     * @return bool whether a field changed
     */
    public function takeFrom(self $parent): bool
    {
        if ($parent->sku !== $this->parentSku()) {
            throw InvalidValue::because(\sprintf('The product %s inherits from %s, not from %s.', $this->sku, $this->parentSku() ?? 'no product', $parent->sku));
        }

        $before = $this->inheritedState();

        if ($this->inherits(InheritedField::Name)) {
            $this->name = self::derivedName($parent, array_diff_key($this->options, $parent->options));
        }

        if ($this->inherits(InheritedField::Price)) {
            $this->takePrice($parent);
        }

        if ($this->inherits(InheritedField::TaxCategory)) {
            $this->taxCategory = $parent->taxCategory;
        }

        if ($this->inherits(InheritedField::Channels)) {
            $this->channels = $parent->channels;
        }

        if ($this->inherits(InheritedField::SerialNumbers)) {
            $this->serialNumbers = $parent->serialNumbers;
        }

        return $before !== $this->inheritedState();
    }

    /**
     * The attributes its variants share and a buyer filters by — the print technique, the cut —, as opposed to its
     * axes, which give each variant its SKU. A variant or a sub-family takes its family's.
     *
     * @param list<string> $properties
     */
    public function defineProperties(array $properties): void
    {
        if (null !== $this->family) {
            throw InvalidValue::because(\sprintf('The product %s takes its properties from its family.', $this->sku));
        }

        $properties = array_values(array_unique($properties));

        if (\count($properties) > self::MAX_PROPERTIES) {
            throw InvalidValue::because(\sprintf('A product has up to %d properties.', self::MAX_PROPERTIES));
        }

        foreach ($properties as $property) {
            $this->checkAttributeName($property);
        }

        $both = array_intersect($properties, $this->axes);

        if ([] !== $both) {
            throw InvalidValue::because($this->optionNotProperty(implode(', ', $both), $this->sku));
        }

        $this->properties = [] === $properties ? null : $properties;
    }

    /**
     * @return list<string> the attributes that are its properties; a variant's are its family's
     */
    public function properties(): array
    {
        return $this->properties ?? [];
    }

    /**
     * Names the type its attributes follow — a kit of the custom fields of products —; `null` gives it none. A variant
     * or a sub-family takes its family's.
     */
    public function assignType(?string $type): void
    {
        if (null !== $this->family) {
            throw InvalidValue::because(\sprintf('The product %s takes its type from its family.', $this->sku));
        }

        if (null !== $type && 1 !== preg_match('/^[a-z0-9][a-z0-9_.-]{0,63}$/D', $type)) {
            throw InvalidValue::because(\sprintf('"%s" is not a product type: up to 64 lowercase letters, digits, "_", "-" or ".", starting with a letter or digit.', $type));
        }

        $this->type = $type;
    }

    public function type(): ?string
    {
        return $this->type;
    }

    /**
     * @return list<string> the axes its variants differ by; none for a product that is no family
     */
    public function axes(): array
    {
        return $this->axes;
    }

    /**
     * Whether it is a family, chosen through its variants and never sold itself.
     */
    public function isFamily(): bool
    {
        return [] !== $this->axes;
    }

    /**
     * The SKU of its family, for a variant.
     */
    public function family(): ?string
    {
        return $this->family;
    }

    /**
     * @return array<string, string> axis → value, in the order of the family's axes; none for a product that is no variant
     */
    public function options(): array
    {
        return $this->options;
    }

    /**
     * Makes it a composite of these parts; none makes it a product of its own again. A family is no composite, and no
     * part is the product itself or named twice.
     *
     * @param list<ProductComponent> $components
     */
    public function composeOf(array $components): void
    {
        if ([] !== $components && $this->isChosenThroughVariants()) {
            throw InvalidValue::because(\sprintf('The product %s is a %s: it is chosen through its variants, not made of parts.', $this->sku, $this->subFamily ? 'sub-family' : 'family'));
        }

        if (\count($components) > self::MAX_COMPONENTS) {
            throw InvalidValue::because(\sprintf('A composite product has up to %d parts.', self::MAX_COMPONENTS));
        }

        $parts = [];

        foreach ($components as $component) {
            if ($component->sku === $this->sku || isset($parts[$component->sku])) {
                throw InvalidValue::because(\sprintf('The product %s names %s once at most, and never itself.', $this->sku, $component->sku));
            }

            $parts[$component->sku] = $component->toArray();
        }

        $this->components = array_values($parts);
    }

    /**
     * @return list<ProductComponent> its parts; none for a product of its own
     */
    public function components(): array
    {
        return array_map(ProductComponent::fromArray(...), $this->components);
    }

    public function isComposite(): bool
    {
        return [] !== $this->components;
    }

    /**
     * Whether each unit sold carries a serial number, which the stock of the logistics module holds; only a physical
     * product is tracked so.
     */
    public function trackSerialNumbers(bool $track = true): void
    {
        if ($track && ProductKind::Physical !== $this->kind) {
            throw InvalidValue::because(\sprintf('The product %s is not physical: it carries no serial numbers.', $this->sku));
        }

        $this->serialNumbers = $track;
    }

    public function tracksSerialNumbers(): bool
    {
        return $this->serialNumbers;
    }

    /**
     * Lets the buyer choose the price, from the base price — the minimum — up to the maximum, or the site's default
     * maximum when none is given; the suggested price, when given, lies between them and is shown first.
     */
    public function payWhatYouWant(?Money $suggested = null, ?Money $maximum = null): void
    {
        $minimum = $this->price;

        foreach ([$suggested, $maximum] as $price) {
            if ($price instanceof Money && !$price->currency->equals($minimum->currency)) {
                throw CatalogRefused::currency(\sprintf('The product %s', $this->sku), $this->currencyCode, $price->currency->code);
            }
        }

        if (($suggested instanceof Money && $suggested->isLessThan($minimum))
            || ($maximum instanceof Money && $maximum->isLessThan($suggested ?? $minimum))) {
            throw InvalidValue::because(\sprintf('The product %s is paid from its base price up: the suggested price, then the maximum, are not below it.', $this->sku));
        }

        $this->payWhatYouWant = true;
        $this->suggestedPrice = $suggested?->minorUnits;
        $this->maximumPrice = $maximum?->minorUnits;
    }

    /**
     * Sells the product at its price again.
     */
    public function fixPrice(): void
    {
        $this->payWhatYouWant = false;
        $this->suggestedPrice = null;
        $this->maximumPrice = null;
    }

    public function isPayWhatYouWant(): bool
    {
        return $this->payWhatYouWant;
    }

    public function suggestedPrice(): ?Money
    {
        return null === $this->suggestedPrice ? null : Money::of($this->suggestedPrice, $this->price->currency);
    }

    public function maximumPrice(): ?Money
    {
        return null === $this->maximumPrice ? null : Money::of($this->maximumPrice, $this->price->currency);
    }

    /**
     * The prices a buyer may choose: from the base price up to the product's maximum, or the default maximum given when
     * it has none; `null` for a product at a fixed price, or without a maximum, or whose default maximum is in another
     * currency or below its suggested price — below its base price when none is suggested.
     */
    public function chosenPrices(?Money $defaultMaximum = null): ?AmountRange
    {
        $maximum = $this->maximumPrice() ?? $defaultMaximum;

        if (!$this->payWhatYouWant || !$maximum instanceof Money || !$maximum->currency->equals($this->price->currency) || $maximum->isLessThan($this->suggestedPrice() ?? $this->price)) {
            return null;
        }

        return AmountRange::of($this->price, $maximum);
    }

    /**
     * Offers community copies at this price, which other buyers fund and people who cannot pay claim; `null` offers
     * none, and keeps what was funded and claimed.
     */
    public function offerCommunityCopies(?Money $copyPrice): void
    {
        if ($copyPrice instanceof Money && !$copyPrice->currency->equals($this->price->currency)) {
            throw CatalogRefused::currency(\sprintf('The product %s', $this->sku), $this->currencyCode, $copyPrice->currency->code);
        }

        if ($copyPrice instanceof Money && !$copyPrice->isPositive()) {
            throw InvalidValue::because(\sprintf('A community copy of %s costs more than zero.', $this->sku));
        }

        $this->communityCopyPrice = $copyPrice?->minorUnits;
    }

    public function communityCopyPrice(): ?Money
    {
        return null === $this->communityCopyPrice ? null : Money::of($this->communityCopyPrice, $this->price->currency);
    }

    /**
     * Keeps the retail price its maker or distributor suggests, more than zero and in the product's currency; `null`
     * forgets it. It never prices a line: the base price and the price books do.
     */
    public function suggestRetailPrice(?Money $price): void
    {
        if ($price instanceof Money && !$price->currency->equals($this->price->currency)) {
            throw CatalogRefused::currency(\sprintf('The product %s', $this->sku), $this->currencyCode, $price->currency->code);
        }

        if ($price instanceof Money && !$price->isPositive()) {
            throw InvalidValue::because(\sprintf('The suggested retail price of %s is more than zero.', $this->sku));
        }

        $this->suggestedRetailPrice = $price?->minorUnits;
    }

    public function suggestedRetailPrice(): ?Money
    {
        return null === $this->suggestedRetailPrice ? null : Money::of($this->suggestedRetailPrice, $this->price->currency);
    }

    /**
     * Stops selling it. Withdrawn for good, it names its successor, which its former page sends to: the product that
     * replaces it, another page, or none, the page then answering `410 Gone`; without one, its page simply answers
     * 404, as for a product withdrawn for a while.
     */
    public function withdraw(?Successor $successor = null): void
    {
        if ($successor?->product === $this->sku) {
            throw InvalidValue::because(\sprintf('The product %s cannot replace itself.', $this->sku));
        }

        $this->active = false;
        $this->successor = $successor?->toString();
    }

    /**
     * Sells it again, its former page its own again.
     */
    public function restore(): void
    {
        $this->active = true;
        $this->successor = null;
    }

    public function successor(): ?Successor
    {
        return null === $this->successor ? null : Successor::fromString($this->successor);
    }

    /**
     * Reserves its sale to an audience, a variant's to its family's as well; `null` opens it to all again.
     */
    public function reserveFor(?Audience $audience): void
    {
        $this->audience = $audience?->toArray();
    }

    /**
     * The people its sale is reserved to; `null` for a sale open to all.
     */
    public function audience(): ?Audience
    {
        // A stored audience no longer readable keeps the sale reserved, to nobody, rather than opening it.
        return null === $this->audience ? null : (Audience::fromArray($this->audience) ?? Audience::nobody());
    }

    /**
     * Gives it its trade codes, replacing those it had: one EAN, one UPC and one ISBN at most; none takes them away.
     */
    public function identifyBy(ProductCode ...$codes): void
    {
        $this->codes = ProductCode::byKind(...$codes);
    }

    /**
     * Its EAN, UPC and ISBN, in that order; a stored code no longer readable is left out.
     *
     * @return list<ProductCode>
     */
    public function codes(): array
    {
        return array_values(array_filter(array_map($this->code(...), ProductCodeKind::cases())));
    }

    public function code(ProductCodeKind $kind): ?ProductCode
    {
        return ProductCode::read($kind, $this->codes[$kind->value] ?? null);
    }

    /**
     * Gives it what the General Product Safety Regulation asks a product sold in the European Union to show; `null`
     * takes it away. A variant does not inherit its family's: the application reads the family's when it has none.
     */
    public function informOnSafety(?SafetyInformation $information): void
    {
        $this->safety = $information?->toArray();
    }

    /**
     * Its safety information; `null` when none was given, or the stored one is no longer readable.
     */
    public function safetyInformation(): ?SafetyInformation
    {
        return SafetyInformation::fromArray($this->safety);
    }

    /**
     * @return class-string<ProductTranslation>
     */
    #[Override]
    public static function translationClass(): string
    {
        return ProductTranslation::class;
    }

    /**
     * @return non-empty-list<string>
     */
    #[Override]
    public static function translatedFields(): array
    {
        return ['name'];
    }

    #[Override]
    public function newTranslation(Locale $locale): ProductTranslation
    {
        return new ProductTranslation($this, $locale);
    }

    /**
     * A variant or a sub-family of the family, below its parent — the family, or the variant's sub-family —, from which
     * it inherits all but the name and the price given.
     *
     * @param array<string, string> $values axis → value, every axis of its level and those above
     */
    private static function below(self $family, self $parent, string $sku, array $values, ?Money $price, ?string $name): self
    {
        $product = self::create($sku, $family->kind, $name ?? self::derivedName($parent, array_diff_key($values, $parent->options)), $price ?? $parent->price, $parent->taxCategory);
        $product->family = $family->sku;
        $product->options = $values;
        $product->channels = $parent->channels;
        $product->visibility = $parent->visibility;
        $product->orderable = $parent->orderable;
        $product->priceShown = $parent->priceShown;
        $product->serialNumbers = $parent->serialNumbers;
        $product->ownFields = array_values(array_filter([null === $name ? null : InheritedField::Name->value, $price instanceof Money ? InheritedField::Price->value : null]));

        if (!$price instanceof Money) {
            $product->takePrice($parent);
        }

        return $product;
    }

    /**
     * The name of a variant or a sub-family that takes its parent's: the parent's, followed by the values of its own
     * level — "T-shirt — black", then "T-shirt — black / M".
     *
     * @param array<string, string> $values
     */
    private static function derivedName(self $parent, array $values): string
    {
        return self::checkedName($parent->name.($parent->subFamily ? ' / ' : ' — ').implode(' / ', $values));
    }

    private function optionNotProperty(string $names, string $sku): string
    {
        return \sprintf('%s is an axis and a property of %s: an axis gives each variant its SKU, a property is a fact its variants share and a buyer filters by.', $names, $sku);
    }

    private function checkAttributeName(string $attribute): void
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $attribute)) {
            throw InvalidValue::because(\sprintf('"%s" is not an attribute name: up to 64 lowercase letters, digits or "_", starting with a letter.', $attribute));
        }
    }

    private function changeOwnFields(InheritedField $field, bool $own): void
    {
        if (null === $this->family) {
            throw InvalidValue::because(\sprintf('The product %s is neither a variant nor a sub-family: it inherits nothing.', $this->sku));
        }

        $this->ownFields = InheritedField::listed($this->ownFields(), $field, $own);
    }

    /**
     * The parent's price, with the moment it was set and its reference price; refused in another currency, or above
     * what a buyer who chooses the price is suggested.
     */
    private function takePrice(self $parent): void
    {
        if ($parent->currencyCode !== $this->currencyCode) {
            throw CatalogRefused::currency(\sprintf('The product %s', $this->sku), $this->currencyCode, $parent->currencyCode);
        }

        if ($parent->priceMinorUnits > ($this->suggestedPrice ?? $this->maximumPrice ?? \PHP_INT_MAX)) {
            throw InvalidValue::because(\sprintf('The product %s is paid from its base price up: its base price stays below its suggested price and its maximum.', $this->sku));
        }

        $this->priceMinorUnits = $parent->priceMinorUnits;
        $this->pricedSince = $parent->pricedSince;
        $this->referencePrice = $parent->referencePrice;
        $this->referenceChargedFrom = $parent->referenceChargedFrom;
        $this->referenceChargedUntil = $parent->referenceChargedUntil;
    }

    /**
     * What `takeFrom()` may change, moments as text: two equal moments are not the same object.
     *
     * @return list<mixed>
     */
    private function inheritedState(): array
    {
        return [
            $this->name,
            $this->priceMinorUnits,
            $this->pricedSince?->format('U.u'),
            $this->referencePrice,
            $this->referenceChargedFrom?->format('U.u'),
            $this->referenceChargedUntil?->format('U.u'),
            $this->taxCategory,
            $this->channels,
            $this->serialNumbers,
        ];
    }

    private static function checkedName(string $name): string
    {
        if ('' === trim($name) || mb_strlen($name) > 255) {
            throw InvalidValue::because('A product name holds 1 to 255 characters, not blank.');
        }

        return $name;
    }

    private static function checkedPrice(string $sku, Money $price): Money
    {
        if ($price->isNegative()) {
            throw InvalidValue::because(\sprintf('The product %s has a negative price.', $sku));
        }

        return $price;
    }

    private static function checkedCategory(string $taxCategory): string
    {
        if ('' === $taxCategory || \strlen($taxCategory) > 64) {
            throw InvalidValue::because('A tax category holds 1 to 64 characters.');
        }

        return $taxCategory;
    }
}
