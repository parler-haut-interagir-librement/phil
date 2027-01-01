<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Infrastructure\Federation;

use Override;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderBundle\Infrastructure\Federation\Contract\ExternalProvider;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalStart;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSettings;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSignIn;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Microsoft as a federated provider of `phil/identity-provider-bundle`, tagged `phil_identity_provider.external_provider`:
 * `/login/with/microsoft` sends the person to Microsoft, and the bundle's callback reads them back here. The bundle then
 * signs in, links or creates the account by its own rules.
 */
final readonly class MicrosoftProvider implements ExternalProvider
{
    public function __construct(
        private MicrosoftSignIn $signIn,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return MicrosoftSettings::NAME;
    }

    #[Override]
    public function label(): string
    {
        return MicrosoftSettings::LABEL;
    }

    /**
     * @throws Refused when Microsoft's endpoints cannot be read
     */
    #[Override]
    public function start(Request $request, string $callbackUrl): ExternalStart
    {
        try {
            $redirect = $this->signIn->start($request->getSession(), $callbackUrl);
        } catch (AuthenticationException) {
            throw Refused::because('external.failed');
        }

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
