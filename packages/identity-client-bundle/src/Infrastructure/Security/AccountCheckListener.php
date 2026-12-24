<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Security;

use Phil\IdentityClientBundle\Application\Contract\UserProvisioner;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Event\CheckRefreshedUserEvent;

/**
 * Deauthenticates a session whose account the {@see UserProvisioner} no longer finds.
 *
 * Symfony asks every user provider of the application in turn, and keeps the session as soon as one of them finds the
 * user: the refusal of the provisioner is lost when another provider accepts the same class.
 */
final readonly class AccountCheckListener
{
    public function __construct(
        private UserProvisioner $provisioner,
        private IdentityUserProvider $users,
    ) {
    }

    public function __invoke(CheckRefreshedUserEvent $event): void
    {
        $token = $event->getToken();
        if (!$this->isProvisioned($token) || $this->users->justFound($event->getRefreshedUser())) {
            return;
        }

        if (!$this->provisioner->find($token->getUserIdentifier()) instanceof UserInterface) {
            $event->setUserChanged(true);
        }
    }

    /**
     * An application may keep its SAML accounts elsewhere: those of the provisioner are named after the identity
     * provider.
     */
    private function isProvisioned(TokenInterface $token): bool
    {
        if (null !== TokenAttribute::integer($token, TokenAttribute::SESSION_STARTED_AT)) {
            return true;
        }

        $identityProvider = TokenAttribute::string($token, TokenAttribute::SAML_IDENTITY_PROVIDER);

        return null !== $identityProvider
            && null !== TokenAttribute::integer($token, TokenAttribute::SAML_SIGNED_IN_AT)
            && str_starts_with($token->getUserIdentifier(), $identityProvider.'|');
    }
}
