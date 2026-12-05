<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Phil\IdentityProviderAppleBundle\Application\Exception\StateNotKept;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * The notifications received, by identifier, so that a notification sent again — a retry of Apple's, or a replay — is
 * acknowledged without being acted on twice.
 *
 * A notification is reserved before it is acted on: the read and the write happen under a lock of the Symfony Lock
 * component, so that of two deliveries at the same time only one acts. The reservation lasts a few minutes; once the
 * notification was acted on it is marked for as long as a notification is accepted, and a failure halfway releases
 * it, so that Apple's retry does the work. A mark the pool does not save throws: Apple is then not acknowledged. Only a
 * hash of the identifier is kept. The pool and the lock store must be shared by every server.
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
        private int $lifetime = 86_400,
        private int $reservation = 300,
    ) {
    }

    /**
     * The stable identifier of a notification, the same on every delivery: what a listener tells deliveries apart by.
     */
    public static function notificationId(string $id): string
    {
        return hash('sha256', AppleSettings::ISSUER."\0".$id);
    }

    public function isKnown(string $id): bool
    {
        return $this->cache->getItem($this->key($id))->isHit();
    }

    /**
     * @return bool true when this delivery may act on the notification; false when it was received before, or is being
     *              acted on by another delivery
     *
     * @throws StateNotKept when the reservation could not be written
     */
    public function reserve(string $id): bool
    {
        $key = $this->key($id);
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
                throw StateNotKept::notification();
            }

            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Marks a reserved notification as acted on, for as long as a notification is accepted.
     *
     * @throws StateNotKept when the mark could not be written
     */
    public function complete(string $id): void
    {
        if (!$this->cache->save($this->cache->getItem($this->key($id))->set(self::RECEIVED)->expiresAfter($this->lifetime))) {
            throw StateNotKept::notification();
        }
    }

    /**
     * Gives a reserved notification back, so that its next delivery acts on it; a release the pool refuses ends with
     * the reservation's few minutes.
     */
    public function release(string $id): void
    {
        $this->cache->deleteItem($this->key($id));
    }

    private function key(string $id): string
    {
        return 'phil_idp_apple.notification.'.hash('xxh128', $id);
    }
}
