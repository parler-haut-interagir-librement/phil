<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional\ModeratedApp;

use Override;
use Phil\ModerationBundle\Application\Contract\CurrentMember;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The member by the identifier the directory knows them by, as an application whose users are no `ModerationMember`.
 */
final readonly class SignedInMember implements CurrentMember
{
    public function __construct(private TokenStorageInterface $tokens)
    {
    }

    #[Override]
    public function member(): ?MemberId
    {
        return MemberId::orNull($this->tokens->getToken()?->getUserIdentifier());
    }
}
