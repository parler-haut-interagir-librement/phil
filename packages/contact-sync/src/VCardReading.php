<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use Phil\Contact\ContactCard;
use Phil\Contact\VCard;

/**
 * A vCard read: the `ContactCard` of what the card maps, the lines it does not map, kept as the server wrote them,
 * and the notices of what was read without being kept.
 */
final readonly class VCardReading
{
    /**
     * @param list<string> $kept    the unfolded lines the card does not map, `UID`, `BDAY` or `PHOTO` for instance
     * @param list<string> $notices what was read without being kept, in plain English
     */
    public function __construct(
        public ContactCard $card,
        public array $kept,
        public array $notices,
    ) {
    }

    /**
     * The vCard 4.0 of a card, the one read or one the application changed since, with the kept lines written back as
     * they were read, so that sending it to the server loses nothing the card does not map.
     */
    public function toVCard(?ContactCard $card = null): string
    {
        $vcard = VCard::of($card ?? $this->card);
        $kept = implode('', array_map($this->fold(...), $this->kept));

        return substr($vcard, 0, -\strlen("END:VCARD\r\n")).$kept."END:VCARD\r\n";
    }

    /**
     * A line folded at 75 octets, never inside a character, as `VCard` folds its own.
     */
    private function fold(string $line): string
    {
        $folded = mb_strcut($line, 0, 75);

        for ($rest = substr($line, \strlen($folded)); '' !== $rest; $rest = substr($rest, \strlen($part))) {
            $part = mb_strcut($rest, 0, 74);
            $folded .= "\r\n ".$part;
        }

        return $folded."\r\n";
    }
}
