<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Infrastructure\Federation;

use Override;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Application\AppleSignIn;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderBundle\Infrastructure\Federation\Contract\ExternalProvider;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalStart;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Apple as a federated provider of `phil/identity-provider-bundle`, tagged `phil_identity_provider.external_provider`:
 * `/login/with/apple` sends the person to Apple, and Apple posts them back to the bundle's callback, read here. The
 * bundle then signs in, links or creates the account by its own rules.
 *
 * The answer is a `POST` from Apple's site, which a session cookie `SameSite=Lax` does not come with: the sign-in is
 * bound to the browser by a cookie of its own, `__Host-phil_idp_apple`, `SameSite=None`, `Secure` and `HttpOnly`,
 * holding random bits whose SHA-256 the attempt keeps.
 */
final readonly class AppleProvider implements ExternalProvider
{
    public const string COOKIE = '__Host-phil_idp_apple';

    public function __construct(
        private AppleSignIn $signIn,
        private AppleSettings $settings,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return AppleSettings::NAME;
    }

    #[Override]
    public function label(): string
    {
        return AppleSettings::LABEL;
    }

    /**
     * @throws Refused when Apple's endpoints cannot be read, or the attempt cannot be kept
     */
    #[Override]
    public function start(Request $request, string $callbackUrl): ExternalStart
    {
        try {
            $redirect = $this->signIn->start($request->cookies->getString(self::COOKIE), $callbackUrl);
        } catch (AuthenticationException) {
            throw Refused::because('external.failed');
        }

        $response = new RedirectResponse($redirect->url);
        $response->headers->setCookie(Cookie::create(
            self::COOKIE,
            $redirect->browser,
            $this->clock->now()->getTimestamp() + $this->settings->attemptLifetime,
            '/',
            null,
            true,
            true,
            false,
            Cookie::SAMESITE_NONE,
        ));

        return new ExternalStart($response, $redirect->state);
    }

    #[Override]
    public function state(Request $request): ?string
    {
        $state = $request->request->all()['state'] ?? null;

        return \is_string($state) ? $state : null;
    }

    #[Override]
    public function finish(Request $request, string $callbackUrl): ExternalIdentity
    {
        return $this->signIn->finish($request->cookies->getString(self::COOKIE), $request->request->all());
    }
}
