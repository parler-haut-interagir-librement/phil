<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\ValueObject;

/**
 * What a visitor narrows a product list to, read from the query string so that a filtered list is a link to share: a
 * category key, only what can be ordered now, and a range of prices in minor units. A value that cannot be one is
 * left out rather than refused, as a list of everything is a fair answer to a mangled link.
 */
final readonly class CatalogueFilter
{
    public const int MAX_CATEGORY_LENGTH = 100;

    private function __construct(
        public ?string $category,
        public bool $availableOnly,
        public ?int $minPrice,
        public ?int $maxPrice,
    ) {
    }

    public static function none(): self
    {
        return new self(null, false, null, null);
    }

    public static function of(?string $category = null, bool $availableOnly = false, ?int $minPrice = null, ?int $maxPrice = null): self
    {
        $category = null === $category ? null : trim($category);
        // Trimmed, the category cannot end with a line break, so `$` needs no `D` to stop before one.
        $category = null === $category || '' === $category || \strlen($category) > self::MAX_CATEGORY_LENGTH || 1 !== preg_match('/^[\w.:-]+$/u', $category) ? null : $category;

        $minPrice = null === $minPrice || $minPrice < 0 ? null : $minPrice;
        $maxPrice = null === $maxPrice || $maxPrice < 0 ? null : $maxPrice;

        if (null !== $minPrice && null !== $maxPrice) {
            [$minPrice, $maxPrice] = [min($minPrice, $maxPrice), max($minPrice, $maxPrice)];
        }

        return new self($category, $availableOnly, $minPrice, $maxPrice);
    }

    /**
     * Reads the filter from a query string's values: `category`, `available` (`1`), `min` and `max` (minor units).
     *
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(array $query): self
    {
        return self::of(
            self::text($query['category'] ?? null),
            '1' === ($query['available'] ?? null),
            self::number($query['min'] ?? null),
            self::number($query['max'] ?? null),
        );
    }

    public function isEmpty(): bool
    {
        return null === $this->category && !$this->availableOnly && null === $this->minPrice && null === $this->maxPrice;
    }

    /**
     * The query string's values of the filter, without those it does not set: what a link to the same list carries.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'category' => $this->category,
            'available' => $this->availableOnly ? '1' : null,
            'min' => null === $this->minPrice ? null : (string) $this->minPrice,
            'max' => null === $this->maxPrice ? null : (string) $this->maxPrice,
        ], static fn (?string $value): bool => null !== $value);
    }

    public function acceptsPrice(int $minorUnits): bool
    {
        return (null === $this->minPrice || $minorUnits >= $this->minPrice) && (null === $this->maxPrice || $minorUnits <= $this->maxPrice);
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    private static function number(mixed $value): ?int
    {
        return \is_string($value) && 1 === preg_match('/^\d{1,12}$/D', $value) ? (int) $value : null;
    }
}
