<?php

declare(strict_types=1);

namespace Phil\Credits\Export;

use Phil\Credits\Credits;
use Phil\Credits\Relator;

/**
 * The credits as a PDF holds them: its document information has one `Author`, and no field for the other roles.
 */
final class PdfCredits
{
    /**
     * The names of the creators, separated by semicolons; `null` without any.
     *
     * @param list<Relator> $creators the roles that make a creator
     */
    public static function author(Credits $credits, array $creators = Credits::CREATORS): ?string
    {
        $names = [];

        foreach ($credits->contributors() as $credited) {
            if ($credited->hasOneOf($creators)) {
                $names[] = $credited->contributor->name;
            }
        }

        return [] === $names ? null : implode('; ', $names);
    }
}
