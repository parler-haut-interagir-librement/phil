<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Psr\Cache\CacheItemPoolInterface;

/**
 * The sign-ins waiting for Apple's answer, kept in a PSR-6 pool rather than in the session: Apple answers by a `POST`
 * from its own site (`form_post`), which a session cookie `SameSite=Lax` does not come with. Each is kept under the
 * SHA-256 of its state, never under the state itself, for as long as a sign-in may wait, and is taken once, whatever
 * comes of it, so that an answer replayed finds nothing.
 */
final readonly class SignInAttempts
{
    public const string PREFIX = 'phil_idp_apple.attempt.';

    public function __construct(
        private CacheItemPoolInterface $pool,
        private int $lifetime = 600,
    ) {
    }

    /**
     * @return bool whether the pool kept the attempt
     */
    public function save(string $state, SignInAttempt $attempt): bool
    {
        $item = $this->pool->getItem($this->key($state));

        return $this->pool->save($item->set([
            'nonce' => $attempt->nonce,
            'redirect_uri' => $attempt->redirectUri,
            'started_at' => $attempt->startedAt,
            'browser' => $attempt->browser,
        ])->expiresAfter($this->lifetime));
    }

    /**
     * The attempt of the state, removed from the pool; null when none is kept, or what is kept is not an attempt.
     */
    public function take(string $state): ?SignInAttempt
    {
        $key = $this->key($state);
        $item = $this->pool->getItem($key);
        $this->pool->deleteItem($key);
        $held = $item->get();

        if (!\is_array($held)
            || !\is_string($held['nonce'] ?? null)
            || !\is_string($held['redirect_uri'] ?? null)
            || !\is_int($held['started_at'] ?? null)
            || !\is_string($held['browser'] ?? null)) {
            return null;
        }

        return new SignInAttempt($held['nonce'], $held['redirect_uri'], $held['started_at'], $held['browser']);
    }

    private function key(string $state): string
    {
        return self::PREFIX.hash('sha256', $state);
    }
}
