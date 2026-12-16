<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Http;

use Phil\OwnershipTransferBundle\Application\Contract\MemberDirectoryInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Who uses the pages, and the sudo mode of Symfony before an offer or a forced transfer.
 *
 * A refusal is Symfony Security's: a visitor is sent to sign in, a member signed in gets a 403. The sudo check carries
 * the votes of the decision on the exception, which is how Symfony's exception listener tells a stale sign-in apart
 * and sends the member to prove it again through the firewall's re-authentication entry point.
 */
final readonly class Access
{
    public const array REAUTHENTICATION = [AuthenticatedVoter::IS_AUTHENTICATED_RECENTLY, AuthenticatedVoter::IS_AUTHENTICATED_VERY_RECENTLY];

    /**
     * @param string $reauthentication the attribute an offer or a forced transfer needs, one of `REAUTHENTICATION`
     */
    public function __construct(
        private AuthorizationCheckerInterface $authorization,
        private MemberDirectoryInterface $members,
        private string $reauthentication = AuthenticatedVoter::IS_AUTHENTICATED_RECENTLY,
    ) {
    }

    /**
     * @throws AccessDeniedException when nobody is signed in
     */
    public function member(): string
    {
        return $this->members->current() ?? throw new AccessDeniedException();
    }

    /**
     * @throws AccessDeniedException when the member did not sign in recently enough
     */
    public function confirmIdentity(): void
    {
        $decision = new AccessDecision();

        if (!$this->authorization->isGranted($this->reauthentication, null, $decision)) {
            $exception = new AccessDeniedException();
            $exception->setAttributes([$this->reauthentication]);
            $exception->setAccessDecision($decision);

            throw $exception;
        }
    }
}
