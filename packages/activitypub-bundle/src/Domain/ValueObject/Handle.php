<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use Phil\ActivitypubBundle\Domain\Exception\InvalidHandle;

/**
 * The name an actor is found by, `name@host`: written `@name@host` for a person on Mastodon, `!name@host` for a
 * group on Lemmy and Mbin, and `acct:name@host` in WebFinger.
 */
final readonly class Handle
{
    /** The user names Mastodon accepts, dots and dashes allowed between the other characters. */
    private const string NAME = '[A-Za-z0-9_](?:[A-Za-z0-9_.-]{0,62}[A-Za-z0-9_])?';

    private const string HOST = '[a-z0-9.-]{1,253}(?::[0-9]{1,5})?';

    private function __construct(
        public string $name,
        public string $host,
    ) {
    }

    /**
     * @throws InvalidHandle when the text is not a handle
     */
    public static function fromString(string $handle): self
    {
        if (1 !== preg_match('/^(?:acct:|[@!])?('.self::NAME.')@('.self::HOST.')$/Di', $handle, $parts)) {
            throw InvalidHandle::of($handle);
        }

        return new self($parts[1], strtolower($parts[2]));
    }

    public function acct(): string
    {
        return 'acct:'.$this->name.'@'.$this->host;
    }

    public function toString(): string
    {
        return $this->name.'@'.$this->host;
    }
}
