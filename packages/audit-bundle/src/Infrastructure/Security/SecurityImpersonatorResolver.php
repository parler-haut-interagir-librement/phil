<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Security;

use Override;
use Phil\AuditBundle\Application\Contract\AuditActor;
use Phil\AuditBundle\Application\Contract\ImpersonatorResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

/**
 * The account behind the Security component's `SwitchUserToken`: the user of its original token, when it names itself
 * with `AuditActor`.
 */
final readonly class SecurityImpersonatorResolver implements ImpersonatorResolver
{
    public function __construct(
        private TokenStorageInterface $tokens,
    ) {
    }

    #[Override]
    public function current(): ?string
    {
        $token = $this->tokens->getToken();
        $impersonator = $token instanceof SwitchUserToken ? $token->getOriginalToken()->getUser() : null;

        return $impersonator instanceof AuditActor ? $impersonator->auditActorId() : null;
    }
}
