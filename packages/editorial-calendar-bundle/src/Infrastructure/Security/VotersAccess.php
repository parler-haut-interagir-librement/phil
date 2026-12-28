<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Security;

use Override;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\UserAuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Asks the voters of the application. Without a voter that knows the attributes, nobody sees the calendar.
 *
 * The secret addresses need the one user provider and the one user checker of the application: with several, nobody
 * follows the calendar until the application says which, or writes its own CalendarAccess.
 */
final readonly class VotersAccess implements CalendarAccess
{
    public const string VIEW = 'PHIL_EDITORIAL_VIEW';

    /** On a PlannedItem, changed or new, or on nothing to open the form of a new one. */
    public const string PLAN = 'PHIL_EDITORIAL_PLAN';

    /** On a PlannedItem. */
    public const string PUBLISH = 'PHIL_EDITORIAL_PUBLISH';

    /**
     * @param UserProviderInterface<UserInterface>|null $users
     */
    public function __construct(
        private ?AuthorizationCheckerInterface $checker = null,
        private ?TokenStorageInterface $tokens = null,
        private ?UserAuthorizationCheckerInterface $userChecker = null,
        private ?UserProviderInterface $users = null,
        private ?UserCheckerInterface $accounts = null,
    ) {
    }

    #[Override]
    public function mayView(): bool
    {
        return $this->checker?->isGranted(self::VIEW) ?? false;
    }

    #[Override]
    public function mayPlan(?PlannedItem $item = null): bool
    {
        return $this->checker?->isGranted(self::PLAN, $item) ?? false;
    }

    #[Override]
    public function mayPublish(PlannedItem $item): bool
    {
        return $this->checker?->isGranted(self::PUBLISH, $item) ?? false;
    }

    #[Override]
    public function mayFollow(string $person): bool
    {
        if (!$this->userChecker instanceof UserAuthorizationCheckerInterface || !$this->users instanceof UserProviderInterface || !$this->accounts instanceof UserCheckerInterface) {
            return false;
        }

        try {
            $user = $this->users->loadUserByIdentifier($person);
            $this->accounts->checkPreAuth($user);
            $this->accounts->checkPostAuth($user);
        } catch (AuthenticationException) {
            // No such account any more, or one disabled, locked or expired.
            return false;
        }

        return $this->userChecker->isGrantedForUser($user, self::VIEW);
    }

    #[Override]
    public function person(): ?string
    {
        return $this->tokens?->getToken()?->getUser()?->getUserIdentifier();
    }
}
