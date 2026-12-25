<?php

declare(strict_types=1);

namespace Phil\Credits\Export;

use Phil\Credits\CreditedContributor;
use Phil\Credits\Credits;
use Phil\Credits\Relator;

/**
 * The credits as the `dc:creator` and `dc:contributor` of an EPUB, each contributor once, in one list or the other. Its
 * `dc:rights` is `$credits->rights->text($terms)`.
 */
final class EpubCredits
{
    /**
     * @param list<Relator> $creators the roles that make a creator
     *
     * @return list<EpubCreator>
     */
    public static function creators(Credits $credits, array $creators = Credits::CREATORS): array
    {
        return self::export($credits, $creators, true);
    }

    /**
     * @param list<Relator> $creators the roles that make a creator, whose holders are left out
     *
     * @return list<EpubCreator>
     */
    public static function contributors(Credits $credits, array $creators = Credits::CREATORS): array
    {
        return self::export($credits, $creators, false);
    }

    /**
     * @param list<Relator> $creators
     *
     * @return list<EpubCreator>
     */
    private static function export(Credits $credits, array $creators, bool $areCreators): array
    {
        $kept = array_values(array_filter($credits->contributors(), static fn (CreditedContributor $credited): bool => $areCreators === $credited->hasOneOf($creators)));

        return array_map(static fn (CreditedContributor $credited): EpubCreator => EpubCreator::from($credited, $creators), $kept);
    }
}
