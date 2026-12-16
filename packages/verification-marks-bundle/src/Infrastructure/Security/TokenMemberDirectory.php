<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Security;

use Override;
use Phil\VerificationMarksBundle\Application\Contract\MemberDirectoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The default directory: the member signed in is the identifier of their Symfony user, and the member a verifier names
 * is the identifier typed, as is. An application whose users sign in by email address gives its own directory, since
 * the library refuses an email address as a member.
 */
final readonly class TokenMemberDirectory implements MemberDirectoryInterface
{
    public function __construct(
        private TokenStorageInterface $tokens,
    ) {
    }

    #[Override]
    public function current(): ?string
    {
        $identifier = $this->tokens->getToken()?->getUserIdentifier();

        return null === $identifier || '' === $identifier ? null : $identifier;
    }

    #[Override]
    public function find(string $entered): ?string
    {
        $entered = trim($entered);

        return '' === $entered ? null : $entered;
    }
}
