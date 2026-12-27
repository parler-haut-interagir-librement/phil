<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Security;

use Override;
use Phil\IdentityClientBundle\Application\Contract\RefreshOutcomes;
use Phil\IdentityClientBundle\Application\Event\LocalSessionEnded;
use Phil\IdentityClientBundle\Application\Event\LocalSessionEndReason;
use Phil\IdentityClientBundle\Application\Event\RefreshTokenRejected;
use Phil\IdentityClientBundle\Application\Event\TokensRefreshed;
use Phil\IdentityClientBundle\Application\Refresh\RefreshOutcome;
use Phil\IdentityClientBundle\Application\Refresh\RefreshStatus;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Attribute\FirewallListenerOrder;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcTokenRefresher;
use Symfony\Component\Security\Http\Exception\OidcInvalidGrantException;
use Symfony\Component\Security\Http\Firewall\AbstractListener;
use Symfony\Component\Security\Http\Firewall\ContextListener;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * Renews the tokens of a session one request at a time, whatever the session handler locks.
 *
 * It stands in for the native refresh listener. A rotating provider treats a refresh token presented twice as stolen
 * and revokes the family: the lock is held per refresh token, and the result is published before the lock is released,
 * so that a request holding the same token applies that result instead of presenting it again.
 *
 * Before the provider is called, a pending outcome is published: when the store does not keep it, the provider is not
 * called and the tokens stay as they are. When the result itself is then lost, the pending outcome stays, and a request
 * holding the same token leaves its tokens as they are instead of presenting the token again.
 *
 * A provider that surely did not process the call is asked again a little later. In any other failure, such as a lost
 * answer, it may have rotated the token: the pending outcome stays and the session gives its refresh token up.
 *
 * A renewed ID token that names another actor than the one who signed in ends the session as a revoked token does.
 *
 * The event of a refresh is dispatched last, once the result is published, applied to the session and the lock released:
 * a subscriber that throws cannot lose tokens the provider has already rotated, and its exception reaches the caller as
 * any other subscriber's would.
 */
#[FirewallListenerOrder(after: ContextListener::class)]
final class SerializedTokenRefreshListener extends AbstractListener
{
    private const float POLL_SECONDS = 0.05;

    /** The messages of cURL and of the PHP streams, the only place where the HTTP client says it. */
    private const string NEVER_CONNECTED = "/could ?n[o']t resolve host|failed to connect to|connection refused/i";

    public function __construct(
        private readonly TokenStorageInterface $tokens,
        private readonly OidcTokenRefresher $refresher,
        private readonly OidcDiscovery $discovery,
        private readonly LockFactory $locks,
        private readonly RefreshOutcomes $outcomes,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly int $leeway,
        private readonly float $waitTimeout,
        private readonly float $lockTtl,
        private readonly string $firewall,
        private readonly DelegationGuard $delegation,
    ) {
    }

    /**
     * Always defers to {@see authenticate()}: on a lazy firewall the security token is not restored yet.
     */
    #[Override]
    public function supports(Request $request): ?bool
    {
        return null;
    }

    #[Override]
    public function authenticate(RequestEvent $event): void
    {
        $token = $this->tokens->getToken();
        if (!$token instanceof TokenInterface || $this->isOfAnotherFirewall($token)) {
            return;
        }

        $refreshToken = TokenAttribute::string($token, TokenAttribute::REFRESH_TOKEN);
        $expiresAt = TokenAttribute::integer($token, TokenAttribute::ACCESS_TOKEN_EXPIRES_AT);
        if (null === $refreshToken || null === $expiresAt || $this->clock->now()->getTimestamp() + $this->leeway < $expiresAt) {
            return;
        }

        $lock = $this->locks->createLock('phil_identity_client.refresh.'.hash('sha256', $refreshToken), $this->lockTtl, false);
        if (!$this->acquire($lock)) {
            $this->logger->warning('Gave up waiting for the refresh of the session tokens; it is tried again on the next request.');

            return;
        }

        $refreshEvent = null;

        try {
            $outcome = $this->outcomes->find($refreshToken);
            if (!$outcome instanceof RefreshOutcome) {
                [$outcome, $refreshEvent] = $this->refresh($token, $refreshToken);
            }

            $this->apply($event->getRequest(), $token, $outcome);
        } finally {
            $lock->release();
        }

        if (null !== $refreshEvent) {
            $this->dispatcher->dispatch($refreshEvent);
        }
    }

    private function acquire(SharedLockInterface $lock): bool
    {
        for ($waited = 0.0; !$lock->acquire(false); $waited += self::POLL_SECONDS) {
            if ($waited >= $this->waitTimeout) {
                return false;
            }

            $this->clock->sleep(self::POLL_SECONDS);
        }

        return true;
    }

    /**
     * Publishes the outcome and returns it with the event to dispatch, which waits until nothing is left to lose.
     *
     * @return array{RefreshOutcome, TokensRefreshed|RefreshTokenRejected|LocalSessionEnded|null}
     */
    private function refresh(TokenInterface $token, #[SensitiveParameter] string $refreshToken): array
    {
        if (!$this->outcomes->publish($refreshToken, new RefreshOutcome(RefreshStatus::Pending))) {
            $this->logger->warning('Could not share that the tokens of the session are being renewed; they stay as they are.');

            return [new RefreshOutcome(RefreshStatus::Unavailable), null];
        }

        try {
            $this->discovery->getConfiguration();
        } catch (AuthenticationException) {
            return [$this->unavailable($refreshToken), null];
        }

        try {
            $this->refresher->refresh($token);
            $outcome = new RefreshOutcome(RefreshStatus::Refreshed, array_intersect_key($token->getAttributes(), array_flip(TokenAttribute::REFRESHED)));
            $event = new TokensRefreshed($token->getUserIdentifier());
            if ($this->delegation->hasAnotherActor($token)) {
                $outcome = new RefreshOutcome(RefreshStatus::Revoked);
                $event = new LocalSessionEnded($token->getUserIdentifier(), TokenAttribute::string($token, TokenAttribute::PROVIDER_SESSION), LocalSessionEndReason::DelegationRefused);
            }
        } catch (OidcInvalidGrantException) {
            $outcome = new RefreshOutcome(RefreshStatus::Revoked);
            $event = new RefreshTokenRejected($token->getUserIdentifier());
        } catch (AuthenticationException $authenticationException) {
            if ($this->wasSurelyNotProcessed($authenticationException)) {
                return [$this->unavailable($refreshToken), null];
            }

            $token->setAttributes(array_diff_key($token->getAttributes(), array_flip([TokenAttribute::REFRESH_TOKEN])));
            $this->logger->error('The renewal of the session tokens failed without telling whether the provider rotated them; the session gives its refresh token up.');

            return [new RefreshOutcome(RefreshStatus::Pending), null];
        }

        $this->share($refreshToken, $outcome);

        return [$outcome, $event];
    }

    private function unavailable(#[SensitiveParameter] string $refreshToken): RefreshOutcome
    {
        $outcome = new RefreshOutcome(RefreshStatus::Unavailable);
        $this->logger->warning('Could not renew the tokens of the session; they stay as they are.');
        $this->share($refreshToken, $outcome);

        return $outcome;
    }

    private function share(#[SensitiveParameter] string $refreshToken, RefreshOutcome $outcome): void
    {
        if (!$this->outcomes->publish($refreshToken, $outcome)) {
            $this->logger->error('Could not share the renewal of the session tokens; the requests holding the previous ones keep them until they expire.');
        }
    }

    /**
     * Only a throttled request, or a connection never opened, prove it: a provider can rotate the token, then answer
     * with a server error.
     */
    private function wasSurelyNotProcessed(AuthenticationException $exception): bool
    {
        $cause = $exception->getPrevious();
        if ($cause instanceof HttpExceptionInterface) {
            return Response::HTTP_TOO_MANY_REQUESTS === $cause->getResponse()->getStatusCode();
        }

        return $cause instanceof TransportExceptionInterface && 1 === preg_match(self::NEVER_CONNECTED, $cause->getMessage());
    }

    /**
     * Firewalls sharing a context share the security token, whose refresh token belongs to one provider only.
     */
    private function isOfAnotherFirewall(TokenInterface $token): bool
    {
        return method_exists($token, 'getFirewallName') && $this->firewall !== $token->getFirewallName();
    }

    /**
     * A revoked outcome carries no attribute. The provider revokes a family it believes stolen, so the whole local
     * session goes with it, whatever else it held: the next request starts anonymous, under a new session identifier.
     */
    private function apply(Request $request, TokenInterface $token, RefreshOutcome $outcome): void
    {
        if (RefreshStatus::Revoked === $outcome->status) {
            $this->tokens->setToken(null);

            if ($request->hasSession()) {
                $request->getSession()->invalidate();
            }
        }

        foreach ($outcome->attributes as $name => $value) {
            $token->setAttribute($name, $value);
        }
    }
}
