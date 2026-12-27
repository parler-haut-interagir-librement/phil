<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Security;

use Override;
use Phil\Reputation\Exception\ReputationExceptionInterface;
use Phil\Reputation\Identifier;
use Phil\ReputationBundle\Application\Contract\CurrentMemberInterface;
use Phil\ReputationBundle\Application\Exception\MemberNotIdentified;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The signed-in member: the user identifier of the security token.
 */
final readonly class CurrentMember implements CurrentMemberInterface
{
    public function __construct(
        private TokenStorageInterface $tokens,
    ) {
    }

    /**
     * @throws MemberNotIdentified when the token names someone no member can be
     */
    #[Override]
    public function current(): ?string
    {
        $identifier = $this->tokens->getToken()?->getUserIdentifier();

        if (null === $identifier) {
            return null;
        }

        try {
            return Identifier::member($identifier);
        } catch (ReputationExceptionInterface) {
            // Without the exception as the previous one: its trace may hold the address.
            throw MemberNotIdentified::byTheToken();
        }
    }
}
