<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Security;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MonotonicClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Semaphore\SemaphoreFactory;
use Symfony\Component\Semaphore\Store\LockStore;

/**
 * A cap on the password hashes computed at once. Argon2id takes tens of mebibytes for each try: a burst of failed
 * sign-ins spread over many accounts passes under the limiters by address and by account, yet a server that hashed
 * them all at once would run out of memory. Each hash takes one of `$slots` places of a semaphore of the Semaphore
 * component, whose `LockStore` keeps each place as a lock of the Lock component; it waits up to `$wait` seconds for one
 * to free, and is refused with `password.busy` past that wait — a refusal that never counts as a wrong password.
 *
 * The locks belong to the server that hashes, so a store local to it — the default, `FlockStore` — caps each server;
 * a lock dies with the process that held it.
 */
final readonly class PasswordCheckSemaphore
{
    public const string MESSAGE_KEY = 'password.busy';

    /** The semaphore's resource: its places are the locks `phil_identity_provider.password_check_0` and on. */
    private const string RESOURCE = 'phil_identity_provider.password_check';

    /** How long a place outlives a process that never gives it back, in seconds, on a store whose locks expire. */
    private const float TTL = 300.0;

    /** The longest pause between two rounds over the slots, in microseconds. */
    private const int PAUSE = 5_000;

    private SemaphoreFactory $semaphores;

    /**
     * @param LockFactory    $locks the locks that hold the places, on a store local to the server
     * @param positive-int   $slots how many hashes run at once
     * @param float          $wait  how long a hash waits for a slot, in seconds
     * @param ClockInterface $clock the clock of the wait, which is monotonic unless a test gives another
     */
    public function __construct(
        LockFactory $locks,
        private int $slots,
        private float $wait,
        private ClockInterface $clock = new MonotonicClock(),
    ) {
        $this->semaphores = new SemaphoreFactory(new LockStore($locks));
    }

    /**
     * @template T
     *
     * @param callable(): T $hash
     *
     * @return T
     *
     * @throws CustomUserMessageAuthenticationException with `password.busy` when no slot frees within the wait
     */
    public function run(callable $hash): mixed
    {
        $deadline = $this->microseconds() + round($this->wait * 1_000_000);
        // Each round over the slots starts at a place drawn by the store, which spreads the load over the slots.
        $semaphore = $this->semaphores->createSemaphore(self::RESOURCE, $this->slots, ttlInSecond: self::TTL, autoRelease: false);

        do {
            if ($semaphore->acquire()) {
                try {
                    return $hash();
                } finally {
                    $semaphore->release();
                }
            }

            $remaining = $deadline - $this->microseconds();

            if ($remaining > 0) {
                $this->clock->sleep(min(self::PAUSE, $remaining) / 1_000_000);
            }
        } while ($remaining > 0);

        throw new CustomUserMessageAuthenticationException(self::MESSAGE_KEY);
    }

    /**
     * The clock, in microseconds.
     */
    private function microseconds(): int
    {
        return (int) $this->clock->now()->format('Uu');
    }
}
