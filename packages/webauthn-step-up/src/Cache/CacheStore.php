<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Cache;

use LogicException;
use Override;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Contract\ChallengeStore;
use Phil\WebauthnStepUp\Contract\ConfirmationStore;
use Phil\WebauthnStepUp\Contract\StoreScope;
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Challenges and confirmations kept in a PSR-6 cache pool every server reaches, such as Redis, Memcached or a
 * database, for sessions shared between servers or an API without session.
 *
 * Every session of a person shares the pool: the scope keeps apart what each of them asked and confirmed, so that a
 * confirmation given in one never serves in another. An empty scope is refused rather than shared.
 *
 * A PSR-6 pool reads then deletes in two steps: of two requests at once, both may get the same confirmation. Put the
 * store under `Symfony\LockedStore` as soon as more than one process serves the site. A delete the pool reports as
 * failed gives nothing back, so that a confirmation the pool may still hold is never spent.
 *
 * Each entry expires on its own: a challenge after the longest timeout a relying party accepts, a confirmation after
 * the longest freshness of an action. `StepUp` checks the real age; the expiry only frees the pool.
 */
final readonly class CacheStore implements ChallengeStore, ConfirmationStore
{
    public const int CHALLENGE_LIFETIME = RelyingParty::MAX_TIMEOUT;

    public const int CONFIRMATION_LIFETIME = SensitiveAction::MAX_AGE;

    public function __construct(
        private CacheItemPoolInterface $pool,
        private StoreScope $scope,
    ) {
    }

    #[Override]
    public function put(string $key, string $value): void
    {
        $item = $this->pool->getItem($this->itemKey('challenge', $key));
        $this->pool->save($item->set($value)->expiresAfter(self::CHALLENGE_LIFETIME));
    }

    #[Override]
    public function take(string $key): ?string
    {
        $itemKey = $this->itemKey('challenge', $key);
        $item = $this->pool->getItem($itemKey);
        $value = $item->get();

        if (!\is_string($value) || !$this->pool->deleteItem($itemKey)) {
            return null;
        }

        return $value;
    }

    #[Override]
    public function save(Confirmation $confirmation): void
    {
        $item = $this->pool->getItem($this->confirmationKey($confirmation->user, $confirmation->actionDigest));
        // Scalars only, as in the session: nothing to unserialize as an object. The person and the action stay out of the
        // pool: whoever reads the entry back names them.
        $item->set([
            $confirmation->confirmedAt,
            $confirmation->credentialId,
            $confirmation->backedUp,
        ]);
        $this->pool->save($item->expiresAfter(self::CONFIRMATION_LIFETIME));
    }

    #[Override]
    public function find(string $user, string $actionDigest): ?Confirmation
    {
        $item = $this->pool->getItem($this->confirmationKey($user, $actionDigest));
        $kept = $item->get();

        if (!\is_array($kept) || !\is_int($kept[0] ?? null) || !\is_string($kept[1] ?? null) || !\is_bool($kept[2] ?? null)) {
            return null;
        }

        return new Confirmation($user, $actionDigest, $kept[0], $kept[1], $kept[2]);
    }

    #[Override]
    public function consume(string $user, string $actionDigest): ?Confirmation
    {
        $confirmation = $this->find($user, $actionDigest);

        if (!$confirmation instanceof Confirmation || !$this->pool->deleteItem($this->confirmationKey($user, $actionDigest))) {
            return null;
        }

        return $confirmation;
    }

    /**
     * The length prefix keeps ("ab", "c") and ("a", "bc") apart.
     */
    private function confirmationKey(string $user, string $actionDigest): string
    {
        return $this->itemKey('confirmation', \strlen($user).':'.$user.$actionDigest);
    }

    /**
     * PSR-6 only promises keys of up to 64 characters among A-Z, a-z, 0-9, `_` and `.`: the prefix and a SHA-224 in hex
     * make 64, and keep the scope, a person's identifier and binary digests out of the pool's keys.
     */
    private function itemKey(string $kind, string $name): string
    {
        $scope = $this->scope->current();

        if ('' === $scope) {
            throw new LogicException('The scope of the store is empty: every session would share its confirmations.');
        }

        return 'step_up.'.hash('sha224', $kind.':'.\strlen($scope).':'.$scope.$name);
    }
}
