<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Level;

use DateTimeImmutable;
use Phil\MembershipBundle\Domain\Exception\MembershipRefused;

/**
 * A kind of membership the organization offers, as the application configures it: its term, its grace period, how
 * it may be used, the members it attaches, the quotas and the products it opens, and the subscription offers that
 * pay it.
 *
 * What it opens is read from the level when asked, never copied into the memberships: a product added to a level
 * opens to its current members too.
 */
final readonly class MembershipLevel
{
    private const string CODE = '/^[a-z0-9][a-z0-9_.-]{0,63}$/D';

    /**
     * @param int|null           $uses            how many uses a membership serves, `null` for no limit
     * @param bool               $parallelUse     whether a membership serves two uses over the same time
     * @param bool               $transferable    whether a membership serves someone other than its holder and attached members
     * @param int                $attachedMembers how many members a holder attaches: a family, an organization's staff
     * @param array<string, int> $quotas          the quantity of each quota the level grants, by key
     * @param list<string>       $offers          the codes of the subscription offers that pay the level
     * @param list<string>       $products        the products the level opens, as the application names them
     */
    public function __construct(
        public string $code,
        public Term $term,
        public int $graceDays = 0,
        public ?int $uses = null,
        public bool $parallelUse = true,
        public bool $transferable = false,
        public int $attachedMembers = 0,
        public array $quotas = [],
        public array $offers = [],
        public array $products = [],
    ) {
        if (1 !== preg_match(self::CODE, $code)) {
            throw MembershipRefused::invalidLevel($code, 'its code is 1 to 64 lowercase letters, digits, dots, dashes or underscores');
        }

        if ($graceDays < 0 || $graceDays > 366) {
            throw MembershipRefused::invalidLevel($code, 'its grace period lasts 0 to 366 days');
        }

        if (null !== $uses && $uses < 1) {
            throw MembershipRefused::invalidLevel($code, 'it serves at least one use');
        }

        if ($attachedMembers < 0) {
            throw MembershipRefused::invalidLevel($code, 'it attaches no negative number of members');
        }

        foreach ($quotas as $quantity) {
            if ($quantity < 0) {
                throw MembershipRefused::invalidLevel($code, 'a quota is zero or more');
            }
        }
    }

    /**
     * The end of the grace period after a membership ending at `$end`.
     */
    public function graceEnd(DateTimeImmutable $end): DateTimeImmutable
    {
        return $end->modify(\sprintf('+%d days', $this->graceDays));
    }

    public function quota(string $key): ?int
    {
        return $this->quotas[$key] ?? null;
    }

    public function opens(string $product): bool
    {
        return \in_array($product, $this->products, true);
    }

    public function paidBy(string $offerCode): bool
    {
        return \in_array($offerCode, $this->offers, true);
    }
}
