<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Application;

use Phil\IdentityProviderGoogleBundle\Application\Exception\StateNotKept;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * The security event tokens received, by issuer and identifier, so that a token sent again — a retry of the
 * transmitter, or a replay — is acknowledged without being acted on twice.
 *
 * A token is reserved before it is acted on: the read and the write happen under a lock of the Symfony Lock component,
 * so that of two deliveries at the same time only one acts. The reservation lasts a few minutes; once the token was
 * acted on it is marked for as long as a token is accepted, and a failure halfway releases it, so that the
 * transmitter's retry does the work. A mark the pool does not save throws: the token is then not acknowledged. Only a
 * hash of the issuer and the identifier is kept. The pool and the lock store must be shared by every server.
 */
final readonly class ReplayGuard
{
    /** The longest the check and the write of a reservation hold its lock, in seconds. */
    private const float LOCK_TTL = 10.0;

    private const string RESERVED = 'reserved';

    private const string RECEIVED = 'received';

    public function __construct(
        private CacheItemPoolInterface $cache,
        private LockFactory $locks,
        private int $lifetime = 604_800,
        private int $reservation = 300,
    ) {
    }

    /**
     * The stable identifier of a token, the same on every delivery: what a listener tells deliveries apart by.
     */
    public static function tokenId(string $issuer, string $id): string
    {
        return hash('sha256', $issuer."\0".$id);
    }

    public function isKnown(string $issuer, string $id): bool
    {
        return $this->cache->getItem($this->key($issuer, $id))->isHit();
    }

    /**
     * @return bool true when this delivery may act on the token; false when it was received before, or is being acted
     *              on by another delivery
     *
     * @throws StateNotKept when the reservation could not be written
     */
    public function reserve(string $issuer, string $id): bool
    {
        $key = $this->key($issuer, $id);
        $lock = $this->locks->createLock($key, self::LOCK_TTL);

        if (!$lock->acquire()) {
            return false;
        }

        try {
            $item = $this->cache->getItem($key);

            if ($item->isHit()) {
                return false;
            }

            if (!$this->cache->save($item->set(self::RESERVED)->expiresAfter($this->reservation))) {
                throw StateNotKept::token();
            }

            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Marks a reserved token as acted on, for as long as a token is accepted.
     *
     * @throws StateNotKept when the mark could not be written
     */
    public function complete(string $issuer, string $id): void
    {
        if (!$this->cache->save($this->cache->getItem($this->key($issuer, $id))->set(self::RECEIVED)->expiresAfter($this->lifetime))) {
            throw StateNotKept::token();
        }
    }

    /**
     * Gives a reserved token back, so that its next delivery acts on it; a release the pool refuses ends with the
     * reservation's few minutes.
     */
    public function release(string $issuer, string $id): void
    {
        $this->cache->deleteItem($this->key($issuer, $id));
    }

    private function key(string $issuer, string $id): string
    {
        return 'phil_idp_google.set.'.hash('xxh128', $issuer."\0".$id);
    }
}
