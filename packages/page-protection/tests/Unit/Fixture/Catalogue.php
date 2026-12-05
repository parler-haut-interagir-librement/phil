<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\PageProtection\Level;
use Phil\PageProtection\Levels;
use Phil\Rules\Condition\Leaf;

/**
 * A catalogue of three levels, from the least strict: a trust level held as a feature, a membership, and a role of
 * administrator; and the grants of the people the tests name.
 */
final class Catalogue
{
    private function __construct()
    {
    }

    public static function levels(): Levels
    {
        return new Levels(
            Level::of('autoconfirmed', new Leaf('access.feature', ['feature' => 'trust:2'])),
            Level::of('supporter', new Leaf('access.feature', ['feature' => 'membership'])),
            Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']])),
        );
    }

    /**
     * `trusted` holds the trust level, `patron` the trust level and the membership, `admin` the trust level only.
     */
    public static function entitlements(): InMemoryEntitlements
    {
        $since = new DateTimeImmutable('2026-01-01 00:00:00');

        return new InMemoryEntitlements()
            ->with('trusted', new Grant('trust:2', $since))
            ->with('patron', new Grant('trust:2', $since), new Grant('membership', $since))
            ->with('admin', new Grant('trust:2', $since))
            ->with('root', new Grant('trust:2', $since), new Grant('membership', $since));
    }
}
