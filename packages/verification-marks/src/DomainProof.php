<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use Phil\VerificationMarks\Exception\InvalidMark;

/**
 * What proves a domain: a token the subject publishes, either in a DNS TXT record or in a file the domain serves.
 *
 * With the name `verification-mark` and the domain `example.org`, the record is `_verification-mark.example.org` and
 * the file `https://example.org/.well-known/verification-mark.txt`; both hold `verification-mark=<token>`, the token
 * being 32 hexadecimal characters.
 */
final readonly class DomainProof
{
    public const string DEFAULT_NAME = 'verification-mark';

    /** The most TXT records read for one proof. */
    public const int MAX_RECORDS = 100;

    /** The most bytes of the file read for one proof. */
    public const int MAX_BODY_BYTES = 65536;

    public function __construct(
        public string $name,
        public string $domain,
        public string $token,
    ) {
        self::name($name);

        if ($domain !== DomainName::of($domain)) {
            throw InvalidMark::because('The domain of a proof is in its ASCII form, as DomainName gives it.');
        }

        if (1 !== preg_match('/^[0-9a-f]{32}$/D', $token)) {
            throw InvalidMark::because('The token of a proof is 32 lowercase hexadecimal characters.');
        }
    }

    /**
     * Checks the name of the record and of the file: 1 to 40 lowercase letters, digits or "-", starting with a letter.
     */
    public static function name(string $name): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $name)) {
            throw InvalidMark::because('The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter.');
        }

        return $name;
    }

    /**
     * The DNS name of the TXT record: `_<name>.<domain>`.
     */
    public function recordName(): string
    {
        return '_'.$this->name.'.'.$this->domain;
    }

    /**
     * What the TXT record, or a line of the file, holds: `<name>=<token>`.
     */
    public function value(): string
    {
        return $this->name.'='.$this->token;
    }

    /**
     * The address of the file, on the domain itself.
     */
    public function wellKnownUrl(): string
    {
        return 'https://'.$this->domain.'/.well-known/'.$this->name.'.txt';
    }

    /**
     * Whether one of the TXT records, or one line of the file, holds the value. Only the first `MAX_RECORDS` records and
     * the first `MAX_BODY_BYTES` bytes of the file are read.
     *
     * @param list<string> $txtRecords the TXT records of `recordName()`, each one's strings joined, as `dns_get_record()`
     *                                 gives them in `txt`
     * @param string|null  $body       the file served at `wellKnownUrl()`, when the application fetched it
     */
    public function isFoundIn(array $txtRecords, ?string $body = null): bool
    {
        $lines = [...\array_slice($txtRecords, 0, self::MAX_RECORDS), ...explode("\n", substr($body ?? '', 0, self::MAX_BODY_BYTES))];

        return array_any($lines, fn (string $line): bool => trim($line) === $this->value());
    }
}
