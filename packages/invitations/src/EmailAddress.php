<?php

declare(strict_types=1);

namespace Phil\Invitations;

use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use SensitiveParameter;

/**
 * An email address in the one form the library compares: the local part in lowercase, the domain in lowercase ASCII,
 * an internationalized domain written in Punycode by the WHATWG host parser of phil/url.
 *
 * The form is for matching, never for sending: the application mails the address it was given. Quoted local parts,
 * comments, IP literals and addresses longer than 254 bytes are refused.
 */
final readonly class EmailAddress
{
    public const int MAX_LENGTH = 254;

    public const int MAX_LOCAL_LENGTH = 64;

    private function __construct(
        public string $local,
        public string $domain,
    ) {
    }

    public static function of(#[SensitiveParameter] string $address): self
    {
        $address = trim($address);

        if ('' === $address || \strlen($address) > self::MAX_LENGTH || !mb_check_encoding($address, 'UTF-8') || 1 === preg_match('/[\s\p{C}"(),:;<>\[\\\\\]]/u', $address)) {
            throw InvalidInvitation::because(\sprintf('An email address is 1 to %d bytes of UTF-8, without spaces, quotes, brackets or control characters.', self::MAX_LENGTH));
        }

        $at = strrpos($address, '@');

        if (false === $at || 0 === $at || \strlen($address) - 1 === $at || $at > self::MAX_LOCAL_LENGTH) {
            throw InvalidInvitation::because(\sprintf('An email address is a local part of 1 to %d bytes, "@" and a domain.', self::MAX_LOCAL_LENGTH));
        }

        $local = mb_strtolower(substr($address, 0, $at), 'UTF-8');

        if (str_contains($local, '@') || str_starts_with($local, '.') || str_ends_with($local, '.') || str_contains($local, '..')) {
            throw InvalidInvitation::because('The local part of an email address holds no "@", and no dot at its ends or twice in a row.');
        }

        return new self($local, self::domain(substr($address, $at + 1)));
    }

    /**
     * A domain in lowercase ASCII, as `of()` reads the domain of an address: a public host name as phil/url reads it, of
     * at least two labels and 253 bytes at the most, never an IP address, `localhost` nor a reserved name.
     */
    public static function domain(string $domain): string
    {
        if ('' === $domain || 1 === preg_match('#[/\\\\?\#@%:\s]#u', $domain)) {
            throw InvalidInvitation::because(\sprintf('"%s" is not a domain name.', $domain));
        }

        try {
            return Url::fromString('https://'.$domain.'/')->host;
        } catch (UrlException) {
            throw InvalidInvitation::because(\sprintf('"%s" is not a domain name.', $domain));
        }
    }

    public function toString(): string
    {
        return $this->local.'@'.$this->domain;
    }

    /**
     * @return array{domain: string}
     */
    public function __debugInfo(): array
    {
        return ['domain' => $this->domain];
    }
}
