<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use Phil\Contact\ContactCard;
use Phil\Contact\VCard;

/**
 * The lines `VCard` writes for a card, unfolded: what the group of a line is found by.
 *
 * @internal
 */
final class VCardLines
{
    /**
     * @return list<string> from `BEGIN:VCARD` to `END:VCARD`
     */
    public static function of(ContactCard $card): array
    {
        return explode("\r\n", rtrim(str_replace("\r\n ", '', VCard::of($card))));
    }

    /**
     * What `VCardReading::$groups` names a line by: the whole line for an email address or a phone number, of which a
     * card has several, the name of its property for the others.
     */
    public static function key(string $line): string
    {
        $name = substr($line, 0, strcspn($line, ';:'));

        return \in_array($name, ['EMAIL', 'TEL'], true) ? $line : $name;
    }

    /**
     * A line folded at 75 octets, never inside a character, as `VCard` folds its own.
     */
    public static function fold(string $line): string
    {
        $folded = mb_strcut($line, 0, 75);

        for ($rest = substr($line, \strlen($folded)); '' !== $rest; $rest = substr($rest, \strlen($part))) {
            $part = mb_strcut($rest, 0, 74);
            $folded .= "\r\n ".$part;
        }

        return $folded."\r\n";
    }
}
