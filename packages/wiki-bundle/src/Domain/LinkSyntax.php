<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain;

use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\ValueObject\WikiLink;

/**
 * The `[[ ]]` links of a text: `[[Title]]`, `[[Title|label]]`, `[[Title#anchor]]` and `[[Title#anchor|label]]`, on
 * one line. A link whose title breaks the rules of a title, or leaves no slug, stays plain text; so does `[[#anchor]]`,
 * which points inside the page itself. In HTML, the title, the anchor and the label are read with their character
 * references decoded, and the offsets still point into the HTML.
 *
 * The reading is bounded: a text longer than the longest content is refused, and no more than the most links are
 * returned.
 */
final class LinkSyntax
{
    /** The most links read in one text. */
    public const int MAX_LINKS = 500;

    public const int MAX_ANCHOR_LENGTH = 191;

    public const int MAX_LABEL_LENGTH = 500;

    private const string LINK = '/\[\[([^\[\]|#\n]*)(?:#([^\[\]|\n]*))?(?:\|([^\[\]\n]*))?\]\]/u';

    private function __construct()
    {
    }

    /**
     * @return list<WikiLink>
     *
     * @throws InvalidWiki when the text is longer than the longest content, or not UTF-8
     */
    public static function find(string $text, bool $html = false): array
    {
        if (\strlen($text) > Identifier::MAX_CONTENT_BYTES || !mb_check_encoding($text, 'UTF-8')) {
            throw InvalidWiki::because(\sprintf('A text read for links is at most %d bytes of UTF-8.', Identifier::MAX_CONTENT_BYTES));
        }

        if (!str_contains($text, '[[')) {
            return [];
        }

        preg_match_all(self::LINK, $text, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL);
        $links = [];

        foreach ($matches as $match) {
            $link = self::read($match, $html);

            if (!$link instanceof WikiLink) {
                continue;
            }

            $links[] = $link;

            if (\count($links) >= self::MAX_LINKS) {
                break;
            }
        }

        return $links;
    }

    /**
     * @param array<array-key, array{?string, int}> $match
     */
    private static function read(array $match, bool $html): ?WikiLink
    {
        $decode = static fn (?string $value): ?string => null === $value ? null : trim($html ? html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8') : $value);
        $title = (string) $decode($match[1][0]);
        $anchor = $decode($match[2][0] ?? null);
        $label = $decode($match[3][0] ?? null);

        if ('' === $anchor) {
            $anchor = null;
        }

        if ('' === $label) {
            $label = null;
        }

        if (null !== $anchor && mb_strlen($anchor) > self::MAX_ANCHOR_LENGTH || null !== $label && mb_strlen($label) > self::MAX_LABEL_LENGTH) {
            return null;
        }

        try {
            $title = Identifier::title($title);
            $slug = Slugs::of($title);
        } catch (InvalidWiki) {
            return null;
        }

        return new WikiLink($title, $slug, $anchor, $label, $match[0][1], \strlen((string) $match[0][0]));
    }
}
