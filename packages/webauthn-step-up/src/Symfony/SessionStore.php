<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Symfony;

use Override;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Contract\ChallengeStore;
use Phil\WebauthnStepUp\Contract\ConfirmationStore;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Challenges and confirmations kept in the Symfony session of the current request: they end with the session, at
 * sign-out among others, and never serve in another browser. The session keeps the last 32 challenges and the last 32
 * confirmations, the oldest forgotten first; the keys are digests, so the session holds no action in clear.
 *
 * Each request works on its own copy of the session, written back at its end: two requests at once both see a
 * confirmation unless the session handler locks the session for the length of a request, as PHP's files and
 * `PdoSessionHandler` do and `RedisSessionHandler` and `MemcachedSessionHandler` do not.
 */
final readonly class SessionStore implements ChallengeStore, ConfirmationStore
{
    public const int MAX_ENTRIES = 32;

    private const string CHALLENGES = '_phil_webauthn_step_up.challenges';

    private const string CONFIRMATIONS = '_phil_webauthn_step_up.confirmations';

    public function __construct(
        private RequestStack $requests,
    ) {
    }

    #[Override]
    public function put(string $key, string $value): void
    {
        $this->write(self::CHALLENGES, $key, $value);
    }

    #[Override]
    public function take(string $key): ?string
    {
        $challenges = $this->read(self::CHALLENGES);
        $value = $challenges[$key] ?? null;
        unset($challenges[$key]);
        $this->requests->getSession()->set(self::CHALLENGES, $challenges);

        return \is_string($value) ? $value : null;
    }

    #[Override]
    public function save(Confirmation $confirmation): void
    {
        $this->write(self::CONFIRMATIONS, $this->key($confirmation->user, $confirmation->actionDigest), [
            $confirmation->user,
            $confirmation->actionDigest,
            $confirmation->confirmedAt,
            $confirmation->credentialId,
            $confirmation->backedUp,
        ]);
    }

    #[Override]
    public function find(string $user, string $actionDigest): ?Confirmation
    {
        $kept = $this->read(self::CONFIRMATIONS)[$this->key($user, $actionDigest)] ?? null;

        if (!\is_array($kept) || !\is_string($kept[0] ?? null) || !\is_string($kept[1] ?? null) || !\is_int($kept[2] ?? null) || !\is_string($kept[3] ?? null) || !\is_bool($kept[4] ?? null)) {
            return null;
        }

        return new Confirmation($kept[0], $kept[1], $kept[2], $kept[3], $kept[4]);
    }

    #[Override]
    public function consume(string $user, string $actionDigest): ?Confirmation
    {
        $confirmation = $this->find($user, $actionDigest);
        $confirmations = $this->read(self::CONFIRMATIONS);
        unset($confirmations[$this->key($user, $actionDigest)]);
        $this->requests->getSession()->set(self::CONFIRMATIONS, $confirmations);

        return $confirmation;
    }

    private function key(string $user, string $actionDigest): string
    {
        return hash('sha256', \strlen($user).':'.$user.$actionDigest);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function read(string $name): array
    {
        $value = $this->requests->getSession()->get($name);

        return \is_array($value) ? $value : [];
    }

    private function write(string $name, string $key, mixed $value): void
    {
        $entries = $this->read($name);
        unset($entries[$key]);
        $entries[$key] = $value;
        $this->requests->getSession()->set($name, \array_slice($entries, -self::MAX_ENTRIES, null, true));
    }
}
