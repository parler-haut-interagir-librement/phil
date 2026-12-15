<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

use Phil\DelegatedAccounts\Exception\InvalidDelegation;

/**
 * The names of rights, such as `orders.view` or `profile.edit`: lowercase words joined by dots, underscores or dashes.
 * An action is checked against an exact name; a pattern with `*` only lists what a delegation shows it may do.
 */
final class Rights
{
    private const string NAME = '/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/D';

    private function __construct()
    {
    }

    /**
     * The rights sorted and without duplicates.
     *
     * @param list<string> $rights
     *
     * @return list<string>
     *
     * @throws InvalidDelegation when a name breaks the rule
     */
    public static function normalize(array $rights): array
    {
        foreach ($rights as $right) {
            if (1 !== preg_match(self::NAME, $right)) {
                throw InvalidDelegation::because(\sprintf('the right "%s" is not a lowercase dotted name', $right));
            }
        }

        $rights = array_unique($rights);
        sort($rights);

        return $rights;
    }

    /**
     * The rights asked for that are not held, sorted: what to tell the person who delegates before an invitation.
     *
     * @param list<string> $requested
     * @param list<string> $held
     *
     * @return list<string>
     */
    public static function missing(array $requested, array $held): array
    {
        $missing = array_unique(array_diff($requested, $held));
        sort($missing);

        return $missing;
    }

    /**
     * The rights a pattern names, where `*` stands for any run of characters: for display only, never to decide.
     *
     * @param list<string> $rights
     *
     * @return list<string>
     */
    public static function matching(string $pattern, array $rights): array
    {
        $expression = '/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/D';

        return array_values(array_filter($rights, static fn (string $right): bool => 1 === preg_match($expression, $right)));
    }
}
