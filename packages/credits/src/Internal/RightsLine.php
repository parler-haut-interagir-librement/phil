<?php

declare(strict_types=1);

namespace Phil\Credits\Internal;

use Phil\Credits\License;
use Phil\Credits\LocalizedText;
use Phil\Credits\Rights;
use Phil\Credits\RightsStatus;
use Phil\Credits\Terms;

/**
 * The rights as sentences, the same in plain text and in HTML.
 *
 * @internal
 */
final class RightsLine
{
    /**
     * @return list<Segment>
     */
    public static function segments(Rights $rights, Terms $terms): array
    {
        $notice = $rights->notice();
        $segments = null === $notice ? [] : [new Segment(self::sentence($notice), name: $rights->holder)];
        $license = $rights->license;

        $segments[] = match ($rights->status) {
            RightsStatus::ToConfirm => new Segment($terms->termsNotStated),
            RightsStatus::Reserved => new Segment($terms->allRightsReserved),
            RightsStatus::Permission => new Segment($terms->usedWithPermission),
            RightsStatus::PublicDomain => new Segment($terms->publicDomain),
            RightsStatus::Licensed => new Segment($terms->licensedUnder),
        };

        if ($license instanceof License) {
            $segments[] = new Segment(self::sentence($license->name), $license->url);
        }

        if ($rights->conditions instanceof LocalizedText) {
            $segments[] = self::localized($rights->conditions, $terms);
        }

        return $segments;
    }

    public static function localized(LocalizedText $text, Terms $terms): Segment
    {
        $language = $text->languageFor($terms->language);

        return new Segment(self::sentence($text->in($terms->language)), language: self::foreign($language, $terms));
    }

    /**
     * The language, when a page in the terms' language has to mark it: two regions are read alike, two scripts are not.
     */
    public static function foreign(string $language, Terms $terms): ?string
    {
        return self::languageAndScript($language) === self::languageAndScript($terms->language) ? null : $language;
    }

    private static function languageAndScript(string $language): string
    {
        return preg_replace('/^([a-z]+(?:-[A-Z][a-z]{3})?).*$/D', '$1', $language) ?? $language;
    }

    public static function sentence(string $text): string
    {
        return 1 === preg_match('/[.!?…。！？؟۔।]$/u', $text) ? $text : $text.'.';
    }
}
