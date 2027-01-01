<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use Phil\Contact\ContactCard;

/**
 * A vCard read: the `ContactCard` of what the card maps, the lines it does not map, kept as the server wrote them,
 * and the notices of what was read without being kept.
 */
final readonly class VCardReading
{
    /**
     * @param list<string>          $kept    the unfolded lines the card does not map, `UID`, `BDAY` or `PHOTO` for instance
     * @param list<string>          $notices what was read without being kept, in plain English
     * @param array<string, string> $groups  the group of each line that had one, `item1` in `item1.EMAIL`, which its
     *                                       label, `item1.X-ABLabel`, names: by the line as `VCard` writes it, unfolded,
     *                                       for an email address or a phone number, by the property for the others
     */
    public function __construct(
        public ContactCard $card,
        public array $kept,
        public array $notices,
        public array $groups = [],
    ) {
    }

    /**
     * The vCard 4.0 of a card, the one read or one the application changed since, with the kept lines written back as
     * they were read, so that sending it to the server loses nothing the card does not map. A line keeps its group; an
     * email address or a phone number the application changed has none, since its label was given to the one before.
     */
    public function toVCard(?ContactCard $card = null): string
    {
        $lines = array_map(function (string $line): string {
            $group = $this->groups[VCardLines::key($line)] ?? null;

            return null === $group ? $line : $group.'.'.$line;
        }, \array_slice(VCardLines::of($card ?? $this->card), 0, -1));

        return implode('', array_map(VCardLines::fold(...), [...$lines, ...$this->kept, 'END:VCARD']));
    }
}
