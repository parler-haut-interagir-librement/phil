<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Application;

use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Domain\Level\MembershipLevel;
use Phil\MembershipBundle\Domain\Level\Term;
use Phil\MembershipBundle\Domain\Level\TermKind;

/**
 * The levels of the bundle's configuration, `phil_membership.levels`, read into a catalogue: once when the container
 * is built, so that a wrong level fails there, then for the service.
 *
 * @phpstan-type LevelConfig array{term: string, months: int, anchor: string, grace_days: int, uses: int|null, parallel_use: bool, transferable: bool, attached_members: int, quotas: array<string, int>, offers: list<string>, products: list<string>}
 */
final class ConfiguredLevels
{
    /**
     * @param array<string, LevelConfig> $levels
     */
    public static function catalog(array $levels): LevelCatalog
    {
        $catalog = [];
        $offers = [];

        foreach ($levels as $code => $level) {
            foreach ($level['offers'] as $offer) {
                if (isset($offers[$offer])) {
                    throw MembershipRefused::invalidLevel($code, \sprintf('the offer "%s" already pays the level "%s"', $offer, $offers[$offer]));
                }

                $offers[$offer] = $code;
            }

            $catalog[] = new MembershipLevel(
                $code,
                self::term($level),
                $level['grace_days'],
                $level['uses'],
                $level['parallel_use'],
                $level['transferable'],
                $level['attached_members'],
                $level['quotas'],
                $level['offers'],
                $level['products'],
            );
        }

        return new LevelCatalog($catalog);
    }

    /**
     * @param LevelConfig $level
     */
    private static function term(array $level): Term
    {
        return match (TermKind::tryFrom($level['term'])) {
            TermKind::Anniversary => Term::anniversary($level['months']),
            TermKind::Fixed => self::fixed($level['months'], $level['anchor']),
            TermKind::Lifetime => Term::lifetime(),
            null => throw MembershipRefused::invalidTerm(\sprintf('"%s" is none of anniversary, fixed or lifetime', $level['term'])),
        };
    }

    private static function fixed(int $months, string $anchor): Term
    {
        if (1 !== preg_match('/^(?<month>\d{2})-(?<day>\d{2})$/D', $anchor, $parts)) {
            throw MembershipRefused::invalidTerm(\sprintf('the anchor "%s" is not a month and a day, as "09-01"', $anchor));
        }

        return Term::fixed($months, (int) $parts['month'], (int) $parts['day']);
    }
}
