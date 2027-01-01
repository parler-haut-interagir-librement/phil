<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use Phil\Contact\ContactCard;
use Phil\Contact\Email;
use Phil\Contact\Exception\InvalidContact;
use Phil\Contact\PersonName;
use Phil\Contact\PhoneLine;
use Phil\Contact\PhoneRole;
use Phil\ContactSync\Exception\UnreadableVCard;
use Phil\Phone\Exception\InvalidPhoneNumber;
use Phil\Phone\Exception\PhoneException;
use Phil\Phone\Metadata\Territories;
use Phil\Phone\PhoneNumber;

/**
 * Reads one vCard (3.0 or 4.0, RFC 6350) into a `ContactCard`, strictly and within bounds.
 *
 * The card maps `FN`, `N`, `ORG` of one component, `TITLE`, `EMAIL` and `TEL`. Every other line — `UID`, `BDAY`,
 * `PHOTO`, `ADR`, `URL`, `IMPP`, `NOTE` — is kept as it was written, unfolded, its colons, its escapes and a birthday
 * without a year (`--0415`) included, and written back by `VCardReading::toVCard()`. A mapped line whose value the card
 * refuses — an email address that is none — is kept too, with a notice. The parameters of a mapped line, `TYPE=work`
 * or `PREF`, are not kept, and a notice says so.
 *
 * A card of `KIND:org` is named by its organisation, `FN`, else `ORG`: its `N`, and an `ORG` that differs from `FN`, are
 * kept as written.
 *
 * A property's name ends at its first colon outside a quoted parameter: `X-LINK;LABEL="a:b":https://example.com`
 * has the value `https://example.com`.
 */
final class VCardReader
{
    public const int MAX_BYTES = 1_048_576;

    public const int MAX_LINES = 5000;

    /** Five in RFC 6350, seven since RFC 9554. */
    private const int NAME_COMPONENTS = 7;

    private const array MAPPED = ['FN', 'N', 'ORG', 'TITLE', 'EMAIL', 'TEL'];

    /** The parameters a mapped line is read with, beyond `VALUE`. */
    private const array READ = ['N' => ['LANGUAGE'], 'TEL' => ['TYPE']];

    private const array ROLES = ['cell' => PhoneRole::Mobile, 'fax' => PhoneRole::Fax, 'text' => PhoneRole::Text, 'pager' => PhoneRole::Pager];

    /**
     * @param ?string $region the country, as two letters, of the phone numbers written without their country code; such
     *                        a number outside the plan of that country is kept as written
     *
     * @throws UnreadableVCard    when the text is too large, not UTF-8, not one vCard, or holds a line without a value
     * @throws InvalidPhoneNumber when the country has no numbering plan
     */
    public static function read(string $vcard, ?string $region = null): VCardReading
    {
        // Checked here, since a number that cannot be parsed is kept without a word.
        if (null !== $region) {
            Territories::region($region);
        }

        if (\strlen($vcard) > self::MAX_BYTES) {
            throw UnreadableVCard::because('it is larger than 1 MiB.');
        }

        if (!mb_check_encoding($vcard, 'UTF-8')) {
            throw UnreadableVCard::because('it is not UTF-8.');
        }

        $lines = array_values(array_filter(explode("\n", (string) preg_replace(["/\r\n?/", "/\n[ \t]/"], ["\n", ''], $vcard)), static fn (string $line): bool => '' !== trim($line)));

        if (\count($lines) > self::MAX_LINES) {
            throw UnreadableVCard::because(\sprintf('it has more than %d lines.', self::MAX_LINES));
        }

        if (\count($lines) < 2 || 0 !== strcasecmp(trim($lines[0]), 'BEGIN:VCARD') || 0 !== strcasecmp(trim($lines[\count($lines) - 1]), 'END:VCARD')) {
            throw UnreadableVCard::because('it is not one vCard, from BEGIN:VCARD to END:VCARD.');
        }

        $texts = ['FN' => null, 'ORG' => null, 'TITLE' => null];
        $structured = null;
        $emails = [];
        $phones = [];
        $kept = [];
        $notices = [];
        $kind = null;
        $taken = [];
        $groups = [];

        foreach (\array_slice($lines, 1, -1) as $index => $line) {
            [$group, $name, $parameters, $value] = self::property($line);

            if (\in_array($name, ['BEGIN', 'END'], true)) {
                throw UnreadableVCard::because('it holds more than one vCard.');
            }

            if (\in_array($name, ['VERSION', 'KIND'], true)) {
                $kind = 'KIND' === $name ? $kind ?? strtolower(trim($value)) : $kind;

                continue;
            }

            $mapped = \in_array($name, self::MAPPED, true) && self::map($name, $parameters, $value, $region, $texts, $structured, $emails, $phones);

            if (!$mapped) {
                $kept[$index] = $line;

                if (\in_array($name, self::MAPPED, true)) {
                    $notices[$index] = self::refused($name);
                }

                continue;
            }

            $taken[$name] = [$index, $line];
            self::group($group, $name, $emails, $phones, $groups);

            if ([] !== array_diff(array_keys($parameters), ['VALUE', ...self::READ[$name] ?? []])) {
                $notices[$index] = $name.': the parameters of the line are not kept.';
            }
        }

        // Decided once every line is read: KIND may come after the lines it gives their meaning to.
        if ('org' === $kind) {
            self::nameOrganization($texts, $structured, $taken, $kept, $notices, $groups);
        }

        try {
            $card = ContactCard::of($texts['FN'], $texts['ORG'], $texts['TITLE'], $emails, $phones, structuredName: $structured);
        } catch (InvalidContact $invalidContact) {
            throw UnreadableVCard::because($invalidContact->getMessage(), $invalidContact);
        }

        return new VCardReading($card, array_values($kept), array_values($notices), $groups);
    }

    /**
     * Moves the name of an organisation's card from the person's fields to `ORG`; the lines the card then no longer
     * holds are kept, at their place among the others. Nothing changes when no line names the organisation.
     *
     * @param array<string, ?string>            $texts
     * @param array<string, array{int, string}> $taken   the last line mapped for each property, with its position
     * @param array<int, string>                $kept    by position
     * @param array<int, string>                $notices by position
     * @param array<string, string>             $groups
     */
    private static function nameOrganization(array &$texts, ?PersonName &$structured, array $taken, array &$kept, array &$notices, array &$groups): void
    {
        $organization = $texts['FN'] ?? $texts['ORG'] ?? null;

        if (null === $organization) {
            return;
        }

        $given = $organization === ($texts['ORG'] ?? null) ? ['N'] : ['N', 'ORG'];

        foreach (array_intersect_key($taken, array_flip($given)) as $name => [$index, $line]) {
            $kept[$index] = $line;
            $notices[$index] = self::refused($name);
            unset($groups[$name]);
        }

        ksort($kept);
        ksort($notices);
        $texts = [...$texts, 'FN' => null, 'ORG' => $organization];
        $structured = null;
    }

    /**
     * Keeps the group of the line just mapped, under what `VCardReading::$groups` names that line by.
     *
     * @param list<Email>           $emails
     * @param list<PhoneLine>       $phones
     * @param array<string, string> $groups
     */
    private static function group(?string $group, string $name, array $emails, array $phones, array &$groups): void
    {
        if (null === $group) {
            return;
        }

        $lines = match ($name) {
            'EMAIL' => VCardLines::of(ContactCard::of(emails: \array_slice($emails, -1))),
            'TEL' => VCardLines::of(ContactCard::of(phones: \array_slice($phones, -1))),
            default => [],
        };

        $groups[array_find($lines, static fn (string $line): bool => str_starts_with($line, $name)) ?? $name] ??= $group;
    }

    private static function refused(string $name): string
    {
        return $name.': a value the card does not hold is kept as written.';
    }

    /**
     * Maps a line into the card's fields; false when the card cannot hold it, or already holds that field.
     *
     * @param array<string, list<string>> $parameters
     * @param array<string, ?string>      $texts      the texts of `FN`, `ORG` and `TITLE`
     * @param list<Email>                 $emails
     * @param list<PhoneLine>             $phones
     */
    private static function map(string $name, array $parameters, string $value, ?string $region, array &$texts, ?PersonName &$structured, array &$emails, array &$phones): bool
    {
        try {
            return match ($name) {
                'EMAIL' => self::add($emails, Email::of(self::text($value))),
                'TEL' => self::add($phones, new PhoneLine(self::role($parameters['TYPE'] ?? []), self::number(preg_replace('/^tel:/i', '', self::text($value)) ?? '', $region))),
                'N' => self::name($parameters['LANGUAGE'][0] ?? null, $value, $structured),
                default => self::field($name, $value, $texts),
            };
        } catch (InvalidContact|PhoneException) {
            return false;
        }
    }

    /**
     * A number with its country code, else one of the country given that its plan knows: parsing alone would make a
     * false number of `555-0123`.
     */
    private static function number(string $text, ?string $region): PhoneNumber
    {
        try {
            return PhoneNumber::parse($text);
        } catch (PhoneException $phoneException) {
            $number = null === $region ? null : PhoneNumber::parse($text, $region);

            return true === $number?->isValid() ? $number : throw $phoneException;
        }
    }

    /**
     * @template T
     *
     * @param list<T> $list
     * @param T       $item
     */
    private static function add(array &$list, mixed $item): bool
    {
        $list[] = $item;

        return true;
    }

    /**
     * The role of a phone line, from its first type that names one, `TYPE="cell,voice"` read as two types; a voice line
     * otherwise.
     *
     * @param list<string> $types
     */
    private static function role(array $types): PhoneRole
    {
        foreach (explode(',', strtolower(implode(',', $types))) as $type) {
            $role = self::ROLES[$type] ?? null;

            if (null !== $role) {
                return $role;
            }
        }

        return PhoneRole::Voice;
    }

    /**
     * A structured name, `family;given;additional;prefixes;suffixes`, then the second family name and the generation of
     * RFC 9554, unless the card already has one. A second family name that is the only one is the family name.
     */
    private static function name(?string $culture, string $value, ?PersonName &$structured): bool
    {
        $components = self::components($value);

        if ($structured instanceof PersonName || \count($components) > self::NAME_COMPONENTS) {
            return false;
        }

        $components = array_pad($components, self::NAME_COMPONENTS, []);
        $family = self::without($components[0], $components[5]);
        $second = $components[5];

        if ([] === $family) {
            [$family, $second] = [[] === $components[0] ? $second : $components[0], []];
        }

        $structured = PersonName::of(
            given: implode(' ', $components[1]),
            family: implode(' ', $family),
            additional: $components[2],
            secondFamily: implode(' ', $second),
            honorific: implode(' ', $components[3]),
            generation: implode(' ', $components[6]),
            credential: implode(', ', self::without($components[4], $components[6])),
            culture: $culture,
        );

        return true;
    }

    /**
     * The values of a component without those RFC 9554 repeats in a component of their own: each leaves once, from the
     * end, as a value or as the last words of the last one, `García Márquez`.
     *
     * @param list<string> $values
     * @param list<string> $repeated
     *
     * @return list<string>
     */
    private static function without(array $values, array $repeated): array
    {
        foreach (array_reverse($repeated) as $value) {
            $found = array_keys($values, $value, true);
            $last = array_key_last($values);

            if ([] !== $found) {
                array_splice($values, $found[array_key_last($found)], 1);
            } elseif (null !== $last && str_ends_with($values[$last], ' '.$value)) {
                $values[$last] = rtrim(substr($values[$last], 0, -\strlen($value)));
            }
        }

        return $values;
    }

    /**
     * `FN`, `TITLE`, or `ORG` of one component, unless the card already has it.
     *
     * @param array<string, ?string> $texts
     */
    private static function field(string $name, string $value, array &$texts): bool
    {
        $text = trim(self::text($value));

        if (null !== ($texts[$name] ?? null) || '' === $text || ('ORG' === $name && 1 < \count(self::split(';', $value)))) {
            return false;
        }

        $texts[$name] = $text;

        return true;
    }

    /**
     * The group, the name, the parameters and the value of a line: the name ends at the first semicolon or colon, the parameters
     * at the first colon outside double quotes.
     *
     * @return array{?string, string, array<string, list<string>>, string}
     */
    private static function property(string $line): array
    {
        if (1 !== preg_match('/^(?:([A-Za-z0-9\-]+)\.)?([A-Za-z0-9\-]+)((?:;[^:";]*(?:"[^"]*"[^:";]*)*)*):(.*)/', $line, $match)) {
            throw UnreadableVCard::because('a line has no value.');
        }

        $parameters = [];
        preg_match_all('/;([A-Za-z0-9\-]+)(?:=((?:"[^"]*"|[^;"])*))?/', $match[3], $found, \PREG_SET_ORDER);

        foreach ($found as $parameter) {
            preg_match_all('/(?|"([^"]*)"|([^,"]+))/', $parameter[2] ?? '', $values);
            $key = strtoupper($parameter[1]);
            $parameters[$key] = [...$parameters[$key] ?? [], ...$values[1]];
        }

        return ['' === $match[1] ? null : $match[1], strtoupper($match[2]), $parameters, $match[4]];
    }

    /**
     * The components of a structured value, split on `;`, and their values, split on `,`, unescaped and trimmed; the
     * empty values are dropped.
     *
     * @return list<list<string>>
     */
    private static function components(string $value): array
    {
        $components = [];

        foreach (self::split(';', $value) as $component) {
            $values = [];

            foreach (self::split(',', $component) as $text) {
                $text = trim(self::text($text));

                if ('' !== $text) {
                    $values[] = $text;
                }
            }

            $components[] = $values;
        }

        return $components;
    }

    /**
     * The parts of a value between the separators that no backslash escapes.
     *
     * @return list<string>
     */
    private static function split(string $separator, string $value): array
    {
        $parts = preg_split('/(?<!\\\\)(?:\\\\\\\\)*\K'.$separator.'/', $value);

        return false === $parts ? [] : $parts;
    }

    private static function text(string $value): string
    {
        return preg_replace_callback('/\\\\(.)/s', static fn (array $match): string => 'n' === strtolower($match[1]) ? "\n" : $match[1], $value) ?? $value;
    }
}
