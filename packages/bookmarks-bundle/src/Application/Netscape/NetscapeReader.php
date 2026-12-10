<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Netscape;

use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;

/**
 * Reads a bookmark file in the Netscape format that browsers, Shaarli and linkding export: the links in their order,
 * each with the note of its `<DD>`, which runs on every line up to the next link or the end of its folder, and the
 * folders of its `<H3>` and `<DL>`. Two links of the same title stay two links. The file is HTML that nobody checks:
 * it is read by its tags alone, never parsed as a document, and nothing in it is trusted.
 */
final class NetscapeReader
{
    /** The largest file read: a browser's export of 100,000 bookmarks stays under it. */
    public const int MAX_BYTES = 16_777_216;

    /** The most links read from one file. */
    public const int MAX_ENTRIES = 100_000;

    private const string TAG = '~<(/?)(A|BR|DD|DL|DT|H3|HR)\b([^>]*)>~i';

    /**
     * @return list<NetscapeEntry>
     *
     * @throws InvalidBookmark when the file is larger than 16 MiB or holds more than 100,000 links
     */
    public function read(string $html): array
    {
        if (\strlen($html) > self::MAX_BYTES) {
            throw InvalidBookmark::because(\sprintf('A bookmark file holds %d bytes at most.', self::MAX_BYTES));
        }

        // The text before the first tag, then for each tag its slash, its name, its attributes and the text after it.
        $parts = preg_split(self::TAG, mb_scrub($html, 'UTF-8'), -1, \PREG_SPLIT_DELIM_CAPTURE);
        $parse = new NetscapeParse();

        foreach (array_chunk(\array_slice(false === $parts ? [] : $parts, 1), 4) as [$slash, $name, $attributes, $text]) {
            $parse->tag(strtoupper($name), '/' === $slash, $attributes);

            if ($parse->reads()) {
                $parse->text($text);
            }
        }

        return $parse->finish();
    }
}
