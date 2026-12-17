<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Support;

use DateTimeImmutable;
use DateTimeZone;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Domain\Level\MembershipLevel;
use Phil\MembershipBundle\Domain\Level\Term;

/**
 * The levels the tests share: a yearly individual membership with a month of grace, a family of four on the calendar
 * year, a ten-visit pass used one visit at a time, and an honorary membership for life.
 */
final class Levels
{
    public static function catalog(): LevelCatalog
    {
        return new LevelCatalog([self::individual(), self::family(), self::pass(), self::honorary()]);
    }

    public static function individual(): MembershipLevel
    {
        return new MembershipLevel('individual', Term::anniversary(12), graceDays: 30, quotas: ['guest-tickets' => 1], offers: ['individual-yearly'], products: ['members-tee']);
    }

    public static function family(): MembershipLevel
    {
        return new MembershipLevel('family', Term::fixed(12), graceDays: 30, attachedMembers: 2, quotas: ['guest-tickets' => 2], offers: ['family-yearly', 'family-monthly'], products: ['members-tee', 'family-picnic']);
    }

    public static function pass(): MembershipLevel
    {
        return new MembershipLevel('pass', Term::anniversary(6), uses: 2, parallelUse: false, transferable: true);
    }

    public static function honorary(): MembershipLevel
    {
        return new MembershipLevel('honorary', Term::lifetime());
    }

    public static function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('America/Toronto'));
    }
}
