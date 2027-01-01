<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Infrastructure\Federation;

use Override;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderBundle\Infrastructure\Federation\Contract\ExternalProvider;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalStart;
use Phil\IdentityProviderDiscordBundle\Application\DiscordSettings;
use Phil\IdentityProviderDiscordBundle\Application\DiscordSignIn;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Discord as a federated provider of `phil/identity-provider-bundle`, tagged `phil_identity_provider.external_provider`:
 * `/login/with/discord` sends the person to Discord, and the bundle's callback reads them back here. The bundle then
 * signs in, links or creates the account by its own rules.
 */
final readonly class DiscordProvider implements ExternalProvider
{
    public function __construct(
        private DiscordSignIn $signIn,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return DiscordSettings::NAME;
    }

    #[Override]
    public function label(): string
    {
        return DiscordSettings::LABEL;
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
