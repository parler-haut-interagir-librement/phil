<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Level;

use Phil\MembershipBundle\Domain\Exception\MembershipRefused;

/**
 * The levels the organization offers.
 */
final readonly class LevelCatalog
{
    /** @var array<string, MembershipLevel> */
    private array $levels;

    /**
     * @param iterable<MembershipLevel> $levels
     */
    public function __construct(iterable $levels)
    {
        $byCode = [];

        foreach ($levels as $level) {
            $byCode[$level->code] = $level;
        }

        $this->levels = $byCode;
    }

    public function get(string $code): MembershipLevel
    {
        return $this->levels[$code] ?? throw MembershipRefused::unknownLevel($code);
    }

    public function find(string $code): ?MembershipLevel
    {
        return $this->levels[$code] ?? null;
    }

    /**
     * The level a subscription offer pays; `null` when the offer is no membership.
     */
    public function paidBy(string $offerCode): ?MembershipLevel
    {
        foreach ($this->levels as $level) {
            if ($level->paidBy($offerCode)) {
                return $level;
            }
        }

        return null;
    }

    /**
     * The codes of the levels that open a product; none when the product is open to anyone.
     *
     * @return list<string>
     */
    public function opening(string $product): array
    {
        $codes = [];

        foreach ($this->levels as $level) {
            if ($level->opens($product)) {
                $codes[] = $level->code;
            }
        }

        return $codes;
    }
}
