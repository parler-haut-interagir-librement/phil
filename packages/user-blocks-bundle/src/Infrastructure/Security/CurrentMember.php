<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Security;

use Override;
use Phil\UserBlocks\Exception\UserBlocksExceptionInterface;
use Phil\UserBlocks\Identifier;
use Phil\UserBlocksBundle\Application\Contract\CurrentMemberInterface;
use Phil\UserBlocksBundle\Application\Exception\MemberNotIdentified;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The signed-in member, as `UserBlocks` names them: the user identifier of the security token.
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
        } catch (UserBlocksExceptionInterface) {
            // Without the exception as the previous one: its trace may hold the address.
            throw MemberNotIdentified::byTheToken();
        }
    }
}
