<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use InvalidArgumentException;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * An address book on a CardDAV server — Nextcloud, iCloud, Fastmail, Radicale — and how to sign in to it.
 *
 * Its address is an HTTPS one with a host name, checked by `phil/url`. Every path the server answers with must stay in
 * the address book: same scheme, host and port, under its path, with no query. A path that leaves it is refused, so a
 * server cannot send the credentials elsewhere nor make the client write outside the book.
 */
final readonly class AddressBook
{
    public Url $url;

    /** The path of the book, ending with a slash. */
    public string $path;

    public function __construct(
        Url|string $url,
        public Credentials $credentials,
    ) {
        try {
            $url = $url instanceof Url ? $url : Url::fromString($url);
        } catch (InvalidUrl $invalidUrl) {
            throw new InvalidArgumentException('An address book is a web address.', previous: $invalidUrl);
        }

        if ('https' !== $url->scheme || null !== $url->query || null !== $url->fragment) {
            throw new InvalidArgumentException('An address book is reached over HTTPS, at an address without a query nor a fragment.');
        }

        $this->url = $url;
        $this->path = rtrim($url->path, '/').'/';
    }

    /**
     * The path of a new card, named after its `UID`: letters, digits, dots, dashes and underscores, as servers expect.
     */
    public function cardHref(string $uid): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]{0,199}$/D', $uid)) {
            throw new InvalidArgumentException('A card is named after a UID of 1 to 200 letters, digits, dots, dashes and underscores.');
        }

        return $this->path.$uid.'.vcf';
    }

    /**
     * The path a server answered with, checked to stay in the address book; null when it does not.
     */
    public function href(string $href): ?string
    {
        $origin = $this->origin();

        if (str_starts_with($href, '/')) {
            $href = $origin.$href;
        }

        try {
            $url = Url::fromString($href);
        } catch (InvalidUrl) {
            return null;
        }

        if (!str_starts_with($url->toString(), $origin.'/') || null !== $url->query || null !== $url->fragment || !str_starts_with($url->path, $this->path)) {
            return null;
        }

        return $url->path;
    }

    /**
     * The address a path of the book is sent to.
     */
    public function address(string $href): string
    {
        return $this->origin().$href;
    }

    private function origin(): string
    {
        return 'https://'.$this->url->host.(null === $this->url->port ? '' : ':'.$this->url->port);
    }
}
