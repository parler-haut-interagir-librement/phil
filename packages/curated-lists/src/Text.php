<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use Phil\CuratedLists\Exception\InvalidCuratedList;

/**
 * The check of the texts a member writes: UTF-8, trimmed, bounded, without a control character but, where allowed, a
 * line break.
 *
 * @internal
 */
final class Text
{
    private function __construct()
    {
    }

    /**
     * @throws InvalidCuratedList
     */
    public static function check(string $text, int $max, bool $multiline, string $name): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidCuratedList::because(\sprintf('The %s is UTF-8.', $name));
        }

        $text = trim(str_replace("\r\n", "\n", $text));
        $controls = $multiline ? '/[^\P{C}\n]/u' : '/\p{C}/u';

        if (mb_strlen($text, 'UTF-8') > $max || 1 === preg_match($controls, $text)) {
            throw InvalidCuratedList::because(\sprintf('The %s is at most %d characters, without a control character%s.', $name, $max, $multiline ? ' other than a line break' : ''));
        }

        return $text;
    }
}
