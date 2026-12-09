<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Symfony;

use Closure;
use Override;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Contract\ChallengeStore;
use Phil\WebauthnStepUp\Contract\ConfirmationStore;
use Symfony\Component\Lock\LockFactory;

/**
 * Puts a store shared by every server, over a cache or a database, under a symfony/lock lock for each person and
 * action: of two requests that spend the same confirmation at once, the second waits, then finds it gone; the same
 * for a challenge answered twice at once. Writes take the lock too, so that a confirmation saved while another is
 * consumed is not deleted with it. Reads do not.
 *
 * The lock adds nothing to a store each request reads a copy of, such as the session: there, the session handler's own
 * lock is what counts.
 */
final readonly class LockedStore implements ChallengeStore, ConfirmationStore
{
    /** Seconds a lock lives if its process dies holding it; a store call takes milliseconds. */
    public const float TTL = 30.0;

    private const string PREFIX = 'phil_webauthn_step_up.';

    public function __construct(
        private ChallengeStore $challenges,
        private ConfirmationStore $confirmations,
        private LockFactory $locks,
    ) {
    }

    #[Override]
    public function put(string $key, string $value): void
    {
        $this->locked('challenge:'.$key, fn () => $this->challenges->put($key, $value));
    }

    #[Override]
    public function take(string $key): ?string
    {
        return $this->locked('challenge:'.$key, fn (): ?string => $this->challenges->take($key));
    }

    #[Override]
    public function save(Confirmation $confirmation): void
    {
        $this->locked($this->confirmationKey($confirmation->user, $confirmation->actionDigest), fn () => $this->confirmations->save($confirmation));
    }

    #[Override]
    public function find(string $user, string $actionDigest): ?Confirmation
    {
        return $this->confirmations->find($user, $actionDigest);
    }

    #[Override]
    public function consume(string $user, string $actionDigest): ?Confirmation
    {
        return $this->locked($this->confirmationKey($user, $actionDigest), fn (): ?Confirmation => $this->confirmations->consume($user, $actionDigest));
    }

    /**
     * The length prefix keeps ("ab", "c") and ("a", "bc") apart.
     */
    private function confirmationKey(string $user, string $actionDigest): string
    {
        return 'confirmation:'.\strlen($user).':'.$user.$actionDigest;
    }

    /**
     * Lock names are hashed: a person's identifier and binary digests stay out of the lock store, and every name fits
     * the length and characters any lock store accepts.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    private function locked(string $name, Closure $work): mixed
    {
        // Released by the finally below, not left to the destructor: the lock ends with the store call.
        $lock = $this->locks->createLock(self::PREFIX.hash('sha256', $name), self::TTL, autoRelease: false);
        $lock->acquire(true);

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
