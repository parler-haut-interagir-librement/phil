<?php

declare(strict_types=1);

namespace Phil\Credits;

/**
 * A contributor with every role the work credits them for, in the order they first come.
 */
final readonly class CreditedContributor
{
    /**
     * @param list<Role> $roles
     */
    public function __construct(
        public Contributor $contributor,
        public array $roles,
    ) {
    }

    /**
     * @param list<Relator> $relators
     */
    public function hasOneOf(array $relators): bool
    {
        return array_any($this->roles, static fn (Role $role): bool => \in_array($role->relator, $relators, true));
    }
}
