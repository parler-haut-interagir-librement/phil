<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\ValueObject;

use Phil\CommerceBundle\Domain\ValueObject\Identifier;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * Who looks at the catalogue, as a reserved sale asks: the customer, by the stable identifier the application gives
 * them, and the customer groups they belong to — those of their account, and those an accepted invitation link opened.
 */
final readonly class Shopper
{
    /** The groups of a shopper, at most. */
    public const int MAX_GROUPS = 50;

    /**
     * @param list<string> $groups
     */
    private function __construct(
        public ?string $customer,
        public array $groups,
    ) {
    }

    /**
     * @param string|null  $customer the customer's stable identifier, as an order keeps it; `null` for a guest
     * @param list<string> $groups   the customer groups, as the application names them
     */
    public static function of(?string $customer, array $groups = []): self
    {
        return new self(null === $customer ? null : Identifier::check($customer, 'customer'), self::checkedGroups($groups));
    }

    /**
     * A guest of no group: what a reserved sale admits least.
     */
    public static function guest(): self
    {
        return new self(null, []);
    }

    /**
     * The same shopper in more groups: those the grant of an invitation link names, once it is accepted.
     *
     * @param list<string> $groups
     */
    public function joining(array $groups): self
    {
        return new self($this->customer, self::checkedGroups([...$this->groups, ...$groups]));
    }

    /**
     * @param list<string> $groups
     *
     * @return list<string>
     */
    private static function checkedGroups(array $groups): array
    {
        $groups = Audience::checkedGroups($groups);

        if (\count($groups) > self::MAX_GROUPS) {
            throw InvalidValue::because(\sprintf('A shopper belongs to %d groups at most.', self::MAX_GROUPS));
        }

        return $groups;
    }
}
