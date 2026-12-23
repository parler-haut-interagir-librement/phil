<?php

declare(strict_types=1);

namespace Phil\Indexnow;

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Url\Url;

/**
 * The key a site proves it owns its addresses with: 8 to 128 letters of `a-z`, `A-Z`, digits and hyphens, served as
 * the whole body of a text file. Without a location, the file is `/{key}.txt` at the root of the host; with one, it is
 * at that address, and only the addresses under its folder may be submitted with it.
 *
 * The key is not a secret, since anyone may read the file; it still lives in the application's secrets, so that a
 * copy of the code does not submit for the site.
 */
final readonly class Key
{
    public const int MIN_LENGTH = 8;

    public const int MAX_LENGTH = 128;

    public string $value;

    /**
     * @throws InvalidIndexNow when the key holds another character or has another length, or the location is not a
     *                         text file named after it
     */
    public function __construct(
        string $value,
        public ?Url $location = null,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9-]{8,128}$/D', $value)) {
            throw InvalidIndexNow::because(\sprintf('An IndexNow key is %d to %d letters, digits or hyphens; "%s" is not.', self::MIN_LENGTH, self::MAX_LENGTH, mb_substr($value, 0, 40)));
        }

        if ($location instanceof Url && (null !== $location->query || null !== $location->fragment || !str_ends_with($location->path, '/'.$value.'.txt'))) {
            throw InvalidIndexNow::because(\sprintf('The key file is named after the key, "%s.txt", without a query or a fragment; "%s" is not.', $value, $location->toString()));
        }

        $this->value = $value;
    }

    /**
     * A new key of 32 hexadecimal digits, for an application to keep in its secrets.
     */
    public static function generate(): self
    {
        return new self(sodium_bin2hex(random_bytes(16)));
    }

    /**
     * The path the key file is served at on its host: `/{key}.txt`, or the path of its location.
     */
    public function filePath(): string
    {
        return $this->location->path ?? '/'.$this->value.'.txt';
    }

    /**
     * Whether the key vouches for an address of its host: any of them without a location; with one, those of the same
     * scheme and port under the folder of the key file.
     */
    public function covers(Url $url): bool
    {
        if (!$this->location instanceof Url) {
            return true;
        }

        $folder = substr($this->location->path, 0, -\strlen($this->value) - 4);

        return $url->scheme === $this->location->scheme && $url->port === $this->location->port && str_starts_with($url->path, $folder);
    }
}
