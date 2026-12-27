<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Keys;

use Phil\ActivitypubBundle\Domain\Contract\ActorKeyStore;
use Phil\ActivitypubBundle\Domain\Exception\UnreadableKey;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * The keys of the actors of the site, made the first time each is asked for, and replaced by a rotation. A LocalActors
 * service that takes its keys here never handles them itself.
 */
final readonly class KeyRing
{
    private const int BITS = 2048;

    public function __construct(
        private ActorKeyStore $keys,
    ) {
    }

    public function current(Address $actor): ActorKey
    {
        return $this->keys->current($actor) ?? $this->next($actor, 1);
    }

    /**
     * Replaces the key of the actor and erases the old one. KeyRotation does it and tells the other servers.
     */
    public function rotate(Address $actor): ActorKey
    {
        $key = $this->next($actor, ($this->keys->current($actor)->number ?? 0) + 1);
        $this->keys->removeBefore($actor, $key->number);

        return $key;
    }

    /**
     * Two processes may make the same key at once: the first one kept is the one both use.
     */
    private function next(Address $actor, int $number): ActorKey
    {
        $key = $this->make($actor, $number);

        return $this->keys->add($key) ? $key : $this->keys->current($actor) ?? $key;
    }

    /**
     * RSA, since Mastodon, Lemmy and Mbin check no other signature.
     */
    private function make(Address $actor, int $number): ActorKey
    {
        $pair = openssl_pkey_new(['private_key_bits' => self::BITS, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);

        if (false === $pair || !openssl_pkey_export($pair, $private)) {
            throw UnreadableKey::notMade();
        }

        $details = openssl_pkey_get_details($pair);

        \assert(\is_string($private));
        \assert(\is_array($details));
        \assert(\is_string($details['key'] ?? null));

        return new ActorKey($actor, $number, $details['key'], $private);
    }
}
