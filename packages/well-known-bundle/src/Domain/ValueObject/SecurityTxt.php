<?php

declare(strict_types=1);

namespace Phil\WellKnownBundle\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Phil\WellKnownBundle\Domain\Exception\InvalidValue;

/**
 * A security.txt file (RFC 9116): how to report a vulnerability, until when the file holds.
 *
 * `Contact` (one or more) and `Expires` (once) are required. Each value is checked against what its field takes:
 * contacts are `mailto:`, `tel:` or `https://` URIs; `Encryption` an `https://`, `dns:` or `openpgp4fpr:` URI;
 * `Acknowledgments`, `Canonical`, `Policy` and `Hiring` `https://` URIs; `Preferred-Languages` language tags (RFC 5646),
 * written on one line. No value holds a space or a control character, so that none can add a line of its own.
 * Beyond the RFC, the IANA registry adds `CSAF`, `https://` URLs of a `provider-metadata.json` (OASIS CSAF 2.0), and
 * `Bug-Bounty`, `True` or `False`.
 *
 * The file is written with its comments first, then its fields in the order of the RFC, one per line, `Expires` in
 * UTC, then those of the registry. A comment is any text but a control character (C0, DEL or C1) or a line or
 * paragraph separator, which a reader might take for the end of its line.
 */
final readonly class SecurityTxt
{
    public const int MAX_VALUE_LENGTH = 2048;

    /**
     * The fields of the IANA registry of security.txt fields, as of its update of 2026-03-07.
     */
    public const array FIELDS = ['Acknowledgments', 'Canonical', 'Contact', 'CSAF', 'Expires', 'Encryption', 'Hiring', 'Policy', 'Preferred-Languages', 'Bug-Bounty'];

    private const string LANGUAGE_TAG = '/^[A-Za-z]{1,8}(?:-[A-Za-z0-9]{1,8})*$/D';

    private const string DATE = '/^(\d{4}-\d{2}-\d{2})(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})?)?$/D';

    /** @var list<string> */
    public array $contact;

    /** @var list<string> */
    public array $encryption;

    /** @var list<string> */
    public array $acknowledgments;

    /** @var list<string> */
    public array $preferredLanguages;

    /** @var list<string> */
    public array $canonical;

    /** @var list<string> */
    public array $policy;

    /** @var list<string> */
    public array $hiring;

    /** @var list<string> */
    public array $csaf;

    /** @var list<string> */
    public array $comments;

    /**
     * @param list<string> $contact
     * @param list<string> $encryption
     * @param list<string> $acknowledgments
     * @param list<string> $preferredLanguages
     * @param list<string> $canonical
     * @param list<string> $policy
     * @param list<string> $hiring
     * @param list<string> $csaf
     * @param ?bool        $bugBounty          whether reporters may be paid; the field is left out when null
     * @param list<string> $comments           lines written first, each after a "#"
     *
     * @throws InvalidValue when a field is missing or holds a value it does not take
     */
    public function __construct(
        array $contact,
        public DateTimeImmutable $expires,
        array $encryption = [],
        array $acknowledgments = [],
        array $preferredLanguages = [],
        array $canonical = [],
        array $policy = [],
        array $hiring = [],
        array $csaf = [],
        public ?bool $bugBounty = null,
        array $comments = [],
    ) {
        if ([] === $contact) {
            throw InvalidValue::because('A security.txt file needs at least one Contact.');
        }

        $this->contact = $this->uris('Contact', $contact, ['mailto:', 'tel:', 'https://']);
        $this->encryption = $this->uris('Encryption', $encryption, ['https://', 'dns:', 'openpgp4fpr:']);
        $this->acknowledgments = $this->uris('Acknowledgments', $acknowledgments, ['https://']);
        $this->canonical = $this->uris('Canonical', $canonical, ['https://']);
        $this->policy = $this->uris('Policy', $policy, ['https://']);
        $this->hiring = $this->uris('Hiring', $hiring, ['https://']);
        $this->csaf = $this->uris('CSAF', $csaf, ['https://']);

        foreach ($this->csaf as $csafUrl) {
            if (!str_ends_with($csafUrl, '/provider-metadata.json')) {
                throw InvalidValue::because(\sprintf('CSAF takes the https:// URL of a provider-metadata.json; "%s" is not one.', $csafUrl));
            }
        }

        // preg_match() gives false for text that is not UTF-8, refused with the control characters. NEL (U+0085), LS and
        // PS end a line for some readers, such as Python's splitlines().
        foreach ($comments as $comment) {
            if (\strlen($comment) > self::MAX_VALUE_LENGTH || 0 !== preg_match('/[\p{Cc}\x{2028}\x{2029}]/u', $comment)) {
                throw InvalidValue::because(\sprintf('A comment of security.txt is UTF-8 text without a control character, %d bytes at most.', self::MAX_VALUE_LENGTH));
            }
        }

        $this->comments = $comments;

        foreach ($preferredLanguages as $language) {
            if (1 !== preg_match(self::LANGUAGE_TAG, $language)) {
                throw InvalidValue::because(\sprintf('Preferred-Languages takes language tags such as "en" or "fr-CA"; "%s" is not one.', $language));
            }
        }

        $this->preferredLanguages = $preferredLanguages;
    }

    /**
     * Reads the `Expires` of a configuration: a date, with or without a time and an offset, read in UTC when it has none.
     * A relative date such as "+1 year" is refused, since it would move each time it is read.
     *
     * @throws InvalidValue when the text is not such a date, or names a day the calendar does not have
     */
    public static function expiresAt(string $date): DateTimeImmutable
    {
        if (1 !== preg_match(self::DATE, $date, $matches)) {
            throw InvalidValue::because(\sprintf('Expires takes a date such as "2027-06-30T00:00:00Z"; "%s" is not one.', $date));
        }

        try {
            $expires = new DateTimeImmutable($date, new DateTimeZone('UTC'));
        } catch (Exception) {
            throw InvalidValue::because(\sprintf('Expires names a day the calendar does not have: "%s".', $date));
        }

        // The date keeps the offset it is written with: a day the calendar lacks, such as February 30, rolls over.
        if ($expires->format('Y-m-d') !== $matches[1]) {
            throw InvalidValue::because(\sprintf('Expires names a day the calendar does not have: "%s".', $date));
        }

        return $expires;
    }

    public function toString(): string
    {
        $lines = array_map(static fn (string $comment): string => rtrim('# '.$comment), $this->comments);

        foreach ($this->contact as $contact) {
            $lines[] = 'Contact: '.$contact;
        }

        $lines[] = 'Expires: '.$this->expires->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        foreach (['Encryption' => $this->encryption, 'Acknowledgments' => $this->acknowledgments] as $field => $values) {
            foreach ($values as $value) {
                $lines[] = $field.': '.$value;
            }
        }

        if ([] !== $this->preferredLanguages) {
            $lines[] = 'Preferred-Languages: '.implode(', ', $this->preferredLanguages);
        }

        foreach (['Canonical' => $this->canonical, 'Policy' => $this->policy, 'Hiring' => $this->hiring, 'CSAF' => $this->csaf] as $field => $values) {
            foreach ($values as $value) {
                $lines[] = $field.': '.$value;
            }
        }

        if (null !== $this->bugBounty) {
            $lines[] = 'Bug-Bounty: '.($this->bugBounty ? 'True' : 'False');
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param list<string>           $values
     * @param non-empty-list<string> $schemes
     *
     * @return list<string>
     */
    private function uris(string $field, array $values, array $schemes): array
    {
        foreach ($values as $value) {
            $scheme = array_find($schemes, static fn (string $scheme): bool => str_starts_with(strtolower($value), $scheme));

            if (null === $scheme || \strlen($value) <= \strlen($scheme) || \strlen($value) > self::MAX_VALUE_LENGTH || 1 === preg_match('/[\x00-\x20\x7F]/', $value)) {
                throw InvalidValue::because(\sprintf('%s takes %s URIs without spaces, %d characters at most; "%s" is not one.', $field, implode(', ', $schemes), self::MAX_VALUE_LENGTH, $value));
            }
        }

        return $values;
    }
}
