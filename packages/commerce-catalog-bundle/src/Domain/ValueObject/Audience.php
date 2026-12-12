<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\ValueObject;

use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\ValueObject\Identifier;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * The people a reserved sale is for: customer groups — a club, the subscribers of a newsletter, those who accepted an
 * invitation link — and customers named one by one. Never empty: a sale reserved to nobody is refused, rather than a
 * product nobody can buy.
 *
 * To anyone else the product is hidden — its page answers 404, lists leave it out —, or, when the audience is
 * announced, shown but not orderable.
 */
final readonly class Audience
{
    /** The groups of an audience, at most. */
    public const int MAX_GROUPS = 50;

    /** The customers an audience names one by one, at most: beyond, a group says it better. */
    public const int MAX_CUSTOMERS = 500;

    /**
     * @param list<string> $groups
     * @param list<string> $customers
     */
    private function __construct(
        public array $groups,
        public array $customers,
        public bool $announced,
    ) {
    }

    /**
     * @param list<string> $groups    customer groups, as the application names them
     * @param list<string> $customers customers, by the stable identifier an order keeps
     * @param bool         $announced whether the others see the product, without being able to order it
     */
    public static function of(array $groups = [], array $customers = [], bool $announced = false): self
    {
        $groups = self::checkedGroups($groups);
        $customers = array_values(array_unique(array_map(static fn (string $customer): string => Identifier::check($customer, 'customer'), $customers)));

        if ([] === $groups && [] === $customers) {
            throw InvalidValue::because('An audience names a group or a customer: a sale reserved to nobody sells nothing.');
        }

        if (\count($groups) > self::MAX_GROUPS || \count($customers) > self::MAX_CUSTOMERS) {
            throw InvalidValue::because(\sprintf('An audience names %d groups and %d customers at most.', self::MAX_GROUPS, self::MAX_CUSTOMERS));
        }

        return new self($groups, $customers, $announced);
    }

    /**
     * The audience of a sale whose stored audience is no longer readable: it admits nobody, and hides the product.
     */
    public static function nobody(): self
    {
        return new self([], [], false);
    }

    /**
     * Reads an audience as `toArray()` wrote it; `null` for anything else.
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!\is_array($data) || !\is_array($data['groups'] ?? null) || !\is_array($data['customers'] ?? null) || !\is_bool($data['announced'] ?? null)) {
            return null;
        }

        try {
            return self::of(self::strings($data['groups']), self::strings($data['customers']), $data['announced']);
        } catch (InvalidValue) {
            return null;
        }
    }

    /**
     * @return array{groups: list<string>, customers: list<string>, announced: bool}
     */
    public function toArray(): array
    {
        return ['groups' => $this->groups, 'customers' => $this->customers, 'announced' => $this->announced];
    }

    public function admits(Shopper $shopper): bool
    {
        return (null !== $shopper->customer && \in_array($shopper->customer, $this->customers, true))
            || [] !== array_intersect($shopper->groups, $this->groups);
    }

    /**
     * What a channel's offer becomes for the shopper: unchanged when admitted; otherwise not orderable when announced,
     * hidden when not.
     */
    public function restrict(Offer $offer, Shopper $shopper): Offer
    {
        if ($this->admits($shopper)) {
            return $offer;
        }

        return $this->announced ? Offer::of($offer->visibility, false, $offer->priceShown) : Offer::hidden();
    }

    /**
     * @param list<string> $groups
     *
     * @return list<string>
     *
     * @internal the rule of a group's name, shared with `Shopper`
     */
    public static function checkedGroups(array $groups): array
    {
        foreach ($groups as $group) {
            if (1 !== preg_match('/^[\x21-\x7E]{1,64}$/D', $group)) {
                throw InvalidValue::because(\sprintf('"%s" is not a customer group: 1 to 64 visible ASCII characters.', $group));
            }
        }

        return array_values(array_unique($groups));
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        $strings = [];

        foreach ($values as $value) {
            if (\is_string($value)) {
                $strings[] = $value;
            }
        }

        return $strings;
    }
}
