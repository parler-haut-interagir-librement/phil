<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Fixtures;

use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Condition\AccessConditions;
use Phil\ContentAccess\WhenDenied;
use Phil\Rules\Json\RuleReader;
use Phil\Rules\Rule;

/**
 * The policies the tests decide.
 */
final class Policies
{
    private function __construct()
    {
    }

    /**
     * Restricted to the holders of a feature, with a preview.
     */
    public static function feature(string $feature, bool $preview = true): AccessPolicy
    {
        return AccessPolicy::restricted(self::rule(['type' => 'access.feature', 'operands' => ['feature' => $feature]]))->withPreview($preview);
    }

    /**
     * Restricted to the viewers for whom a fact of the application is present, hidden from the others.
     */
    public static function fact(string $fact): AccessPolicy
    {
        return AccessPolicy::restricted(self::rule(['type' => 'fact.present', 'operands' => ['fact' => $fact]]))->withWhenDenied(WhenDenied::Hidden);
    }

    /**
     * Restricted to a role, locked for the others.
     */
    public static function role(string $role): AccessPolicy
    {
        return AccessPolicy::restricted(self::rule(['type' => 'access.role', 'operands' => ['roles' => [$role]]]));
    }

    /**
     * @param array<string, mixed> $condition
     */
    private static function rule(array $condition): Rule
    {
        return new RuleReader(AccessConditions::types())->fromArray(['version' => 1, 'condition' => $condition]);
    }
}
