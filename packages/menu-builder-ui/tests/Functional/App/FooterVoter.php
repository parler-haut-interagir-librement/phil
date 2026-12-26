<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Functional\App;

use Override;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The administrators edit every menu, the editors the footer only.
 *
 * @extends Voter<'MENU_EDIT', StoredMenu>
 */
final class FooterVoter extends Voter
{
    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return 'MENU_EDIT' === $attribute && $subject instanceof StoredMenu;
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return \in_array('ROLE_ADMIN', $token->getRoleNames(), true) || (\in_array('ROLE_EDITOR', $token->getRoleNames(), true) && 'footer' === $subject->name());
    }
}
