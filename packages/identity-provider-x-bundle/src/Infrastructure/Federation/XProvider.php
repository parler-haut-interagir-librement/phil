<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Infrastructure\Federation;

use Override;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderBundle\Infrastructure\Federation\Contract\ExternalProvider;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalStart;
use Phil\IdentityProviderXBundle\Application\XSettings;
use Phil\IdentityProviderXBundle\Application\XSignIn;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * X as a federated provider of `phil/identity-provider-bundle`, tagged `phil_identity_provider.external_provider`:
 * `/login/with/x` sends the person to X, and the bundle's callback reads them back here. The bundle then
 * signs in, links or creates the account by its own rules.
 */
final readonly class XProvider implements ExternalProvider
{
    public function __construct(
        private XSignIn $signIn,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return XSettings::NAME;
    }

    #[Override]
    public function label(): string
    {
        return XSettings::LABEL;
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
