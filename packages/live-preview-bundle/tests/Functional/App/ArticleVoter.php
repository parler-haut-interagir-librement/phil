<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Functional\App;

use Override;
use Phil\LivePreviewBundle\Tests\Functional\App\Entity\Article;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Whoever is signed in reads an article; only its editor changes it, and whoever writes a new one.
 *
 * @extends Voter<string, Article>
 */
final class ArticleVoter extends Voter
{
    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, ['EDIT', 'VIEW'], true) && $subject instanceof Article;
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUserIdentifier();

        return '' !== $user && ('VIEW' === $attribute || null === $subject->id || $user === $subject->editor);
    }
}
