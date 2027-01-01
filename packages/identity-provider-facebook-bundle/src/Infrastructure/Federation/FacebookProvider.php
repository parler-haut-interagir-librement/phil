<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Infrastructure\Federation;

use Override;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderBundle\Infrastructure\Federation\Contract\ExternalProvider;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalStart;
use Phil\IdentityProviderFacebookBundle\Application\FacebookSettings;
use Phil\IdentityProviderFacebookBundle\Application\FacebookSignIn;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Facebook as a federated provider of `phil/identity-provider-bundle`, tagged `phil_identity_provider.external_provider`:
 * `/login/with/facebook` sends the person to Facebook, and the bundle's callback reads them back here. The bundle then
 * signs in, links or creates the account by its own rules.
 */
final readonly class FacebookProvider implements ExternalProvider
{
    public function __construct(
        private FacebookSignIn $signIn,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return FacebookSettings::NAME;
    }

    #[Override]
    public function label(): string
    {
        return FacebookSettings::LABEL;
    }

    #[Override]
    public function start(Request $request, string $callbackUrl): ExternalStart
    {
        $redirect = $this->signIn->start($request->getSession(), $callbackUrl);

        return new ExternalStart(new RedirectResponse($redirect->url), $redirect->state);
    }

    #[Override]
    public function state(Request $request): ?string
    {
        $state = $request->query->all()['state'] ?? null;

        return \is_string($state) ? $state : null;
    }

    #[Override]
    public function finish(Request $request, string $callbackUrl): ExternalIdentity
    {
        return $this->signIn->finish($request->getSession(), $request->query->all());
    }
}
