<?php

declare(strict_types=1);

namespace Phil\LandingPages;

use Phil\LandingPages\Exception\InvalidLandingPage;

/**
 * The checks every text of a page goes through: what the administration types is kept trimmed, in UTF-8, without the
 * control characters that a browser shows as nothing or as a box.
 *
 * @internal
 */
final class Text
{
    /**
     * @throws InvalidLandingPage when the text is blank, not UTF-8 or holds a control character other than a tab or a
     *                            line break
     */
    public static function required(string $text, string $what): string
    {
        return self::optional($text, $what) ?? throw InvalidLandingPage::because(\sprintf('%s is not blank.', $what));
    }

    /**
     * @return non-empty-string|null null for a blank text: an empty field of the administration's form leaves the part out
     *
     * @throws InvalidLandingPage when the text is not UTF-8 or holds a control character other than a tab or a line break
     */
    public static function optional(?string $text, string $what): ?string
    {
        if (null === $text) {
            return null;
        }

        if (1 !== preg_match('//u', $text)) {
            throw InvalidLandingPage::because(\sprintf('%s is UTF-8.', $what));
        }

        if (1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
            throw InvalidLandingPage::because(\sprintf('%s holds no control character.', $what));
        }

        $trimmed = trim($text);

        return '' === $trimmed ? null : $trimmed;
    }
}
