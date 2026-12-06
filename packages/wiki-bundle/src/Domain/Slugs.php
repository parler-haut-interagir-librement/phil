<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain;

use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * The slug of a title: transliterated to ASCII by the `AsciiSlugger` of symfony/string, lowercased, cut at the last
 * hyphen that fits. Two titles that differ only by case, accents or punctuation share a slug, so a link finds its page
 * however it is typed.
 *
 * A title written in ASCII alone skips the slugger: transliterating changes nothing in it, and the rest is the same
 * replacement of each run of other characters by a hyphen, trimmed and lowercased, in a few string calls rather than
 * the objects of symfony/string (a fifth of the time it took to render the links of a page, one slug per link).
 */
final class Slugs
{
    private static ?AsciiSlugger $slugger = null;

    private function __construct()
    {
    }

    /**
     * @throws InvalidWiki when the title leaves no letter or digit once transliterated
     */
    public static function of(string $title): string
    {
        if (0 === preg_match('/[\x80-\xFF]/', $title)) {
            $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]++/', '-', $title), '-'));
        } else {
            self::$slugger ??= new AsciiSlugger();
            $slug = self::$slugger->slug($title)->lower()->toString();
        }

        if (\strlen($slug) > Identifier::MAX_SLUG_LENGTH) {
            $slug = substr($slug, 0, Identifier::MAX_SLUG_LENGTH + 1);
            $cut = strrpos($slug, '-');
            $slug = substr($slug, 0, false === $cut ? Identifier::MAX_SLUG_LENGTH : $cut);
        }

        if ('' === $slug) {
            throw InvalidWiki::because(\sprintf('The title "%s" leaves no letter or digit for its slug.', mb_scrub(mb_substr($title, 0, 40))));
        }

        return Identifier::slug($slug);
    }
}
