<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Federation;

use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * The intent to link an identity of a provider to the signed-in account, kept in the session by the form of the
 * account page — after a recent proof and with its CSRF token — and taken, once, by the callback of that provider for
 * that account, with the `state` of the start it belongs to. Without it, a session alone that reaches a provider's
 * callback would add a way to sign in to the account; without the state, an answer of another start would take the
 * intent of a link the person left halfway.
 */
final readonly class LinkIntents
{
    public const int LIFETIME = 600;

    private const string KEY = 'phil_identity_provider.external_link';

    public function __construct(
        private ClockInterface $clock,
        private int $lifetime = self::LIFETIME,
    ) {
    }

    public function remember(Request $request, Account $account, string $provider, string $state): void
    {
        $request->getSession()->set(self::KEY, ['account' => $account->id(), 'provider' => $provider, 'state' => $state, 'expires' => $this->clock->now()->getTimestamp() + $this->lifetime]);
    }

    /**
     * Removes the intent of the session, whatever it is, and tells whether it was for this account, this provider
     * and this state, still in time.
     */
    public function take(Request $request, Account $account, string $provider, ?string $state): bool
    {
        if (!$request->hasSession()) {
            return false;
        }

        $intent = $request->getSession()->remove(self::KEY);

        return \is_array($intent)
            && $account->id() === ($intent['account'] ?? null)
            && $provider === ($intent['provider'] ?? null)
            && null !== $state
            && \is_string($intent['state'] ?? null)
            && hash_equals($intent['state'], $state)
            && \is_int($intent['expires'] ?? null)
            && $intent['expires'] >= $this->clock->now()->getTimestamp();
    }
}
