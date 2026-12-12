<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

use DateTimeImmutable;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Internal\Rules;

/**
 * What the organiser accredits and asks: the roles, how many links to published work an applicant shows, the last
 * day to ask, and the places of each role. The proofs are links to work already public, never an identity document
 * (Loi 25, art. 5: only what is necessary).
 */
final readonly class AccreditationPolicy
{
    /** @var non-empty-list<Role> */
    public array $roles;

    public ?DateTimeImmutable $closesOn;

    /** @var array<value-of<Role>, positive-int> */
    public array $capacity;

    /**
     * @param list<Role>         $roles     the roles accredited, each kept once; every role by default
     * @param int                $minProofs the links to published work an applicant shows, 0 to `MAX_PROOFS`
     * @param DateTimeImmutable  $closesOn  the last day to ask, read where it was given; an appeal comes later
     * @param array<string, int> $capacity  the places of a role, by its value; a role not listed has no limit
     *
     * @throws InvalidAccreditation when a part breaks its rule
     */
    public function __construct(array $roles = [], public int $minProofs = 1, ?DateTimeImmutable $closesOn = null, array $capacity = [])
    {
        $accredited = array_values(array_filter(Role::cases(), static fn (Role $role): bool => \in_array($role, $roles, true)));
        $this->roles = [] === $accredited ? Role::cases() : $accredited;

        if ($minProofs < 0 || $minProofs > AccreditationRequest::MAX_PROOFS) {
            throw InvalidAccreditation::because(\sprintf('an applicant shows 0 to %d proofs', AccreditationRequest::MAX_PROOFS));
        }

        $this->closesOn = $closesOn instanceof DateTimeImmutable ? Rules::day($closesOn) : null;
        $places = [];

        foreach (Role::cases() as $role) {
            if (!\array_key_exists($role->value, $capacity)) {
                continue;
            }

            if ($capacity[$role->value] < 1) {
                throw InvalidAccreditation::because(\sprintf('the places of the role "%s" are 1 or more', $role->value));
            }

            $places[$role->value] = $capacity[$role->value];
        }

        foreach (array_keys($capacity) as $key) {
            if (!\array_key_exists($key, $places)) {
                throw InvalidAccreditation::because(\sprintf('"%s" is not a role', $key));
            }
        }

        $this->capacity = $places;
    }

    /**
     * The places of a role, or `null` when it has no limit.
     *
     * @return positive-int|null
     */
    public function capacityOf(Role $role): ?int
    {
        return $this->capacity[$role->value] ?? null;
    }

    /**
     * @param list<string> $proofs
     *
     * @throws InvalidAccreditation when the role is not accredited, the proofs are too few, or the day is after the
     *                              last day to ask
     */
    public function checkRequest(Role $role, array $proofs, DateTimeImmutable $on): void
    {
        if (!\in_array($role, $this->roles, true)) {
            throw InvalidAccreditation::because(\sprintf('the desk does not accredit the role "%s"', $role->value));
        }

        $this->checkProofs($proofs);

        if ($this->closesOn instanceof DateTimeImmutable && Rules::day($on) > $this->closesOn) {
            throw InvalidAccreditation::because('the requests are closed');
        }
    }

    /**
     * @param list<string> $proofs
     *
     * @throws InvalidAccreditation when the proofs are fewer than the policy asks
     */
    public function checkProofs(array $proofs): void
    {
        if (\count($proofs) < $this->minProofs) {
            throw InvalidAccreditation::because(\sprintf('the desk asks for %d links to published work', $this->minProofs));
        }
    }
}
