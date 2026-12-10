<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Abuse;

use Phil\IdentityProviderBundle\Application\Event\IdentityEvent;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\RateLimitBundle\Application\AbuseReporter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * What the bundle reports to the common channel of abuse of `phil/rate-limit-bundle`: a failed sign-in to a known
 * account, an account locked, a refresh token reused, a sign-in refused by `login_throttling` and a registration
 * refused by its limits. The channel names the client by its network; no account, address or identifier is reported.
 *
 * A sign-in to an unknown account records no event: the throttling of the firewall reports a client that keeps trying.
 */
final readonly class AbuseReports
{
    public const string SIGN_IN_FAILED = 'identity_provider.sign_in_failed';

    public const string ACCOUNT_LOCKED = 'identity_provider.account_locked';

    public const string TOKEN_REUSE = 'identity_provider.token_reuse';

    public const string LOGIN_THROTTLED = 'identity_provider.login_throttled';

    public const string REGISTRATION_LIMITED = 'identity_provider.registration_limited';

    public function __construct(
        /** Null when the channel of abuse is off: nothing is reported. */
        private ?AbuseReporter $abuse,
        private RequestStack $requests,
    ) {
    }

    public function onIdentityEvent(IdentityEvent $event): void
    {
        [$kind, $details] = match ($event->type) {
            IdentityEventType::SignInFailed => [self::SIGN_IN_FAILED, ['failures' => $event->context['failures'] ?? null]],
            IdentityEventType::AccountLocked => [self::ACCOUNT_LOCKED, []],
            IdentityEventType::TokenReuseDetected => [self::TOKEN_REUSE, []],
            default => [null, []],
        };

        if (null !== $kind) {
            $this->abuse?->report($kind, $this->requests->getMainRequest(), $details);
        }
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if ($event->getException() instanceof TooManyLoginAttemptsAuthenticationException) {
            $this->abuse?->report(self::LOGIN_THROTTLED, $event->getRequest(), ['firewall' => $event->getFirewallName()]);
        }
    }

    public function registrationLimited(Request $request): void
    {
        $this->abuse?->report(self::REGISTRATION_LIMITED, $request);
    }
}
