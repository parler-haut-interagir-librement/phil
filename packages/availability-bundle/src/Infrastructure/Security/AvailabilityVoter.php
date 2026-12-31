<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Security;

use Override;
use Phil\AvailabilityBundle\Application\Contract\CurrentPerson;
use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Who may do what:
 *
 * - `phil_availability.manage`: everything on every resource, for the role of the configuration;
 * - `phil_availability.own`: the absences and the special dates of the resource whose identifier is the subject, for the
 *   person it is, unless `self_service` is off, and for a manager. Without a subject, those of any resource of theirs.
 *
 * @extends Voter<string, mixed>
 */
final class AvailabilityVoter extends Voter
{
    public const string MANAGE = 'phil_availability.manage';

    public const string OWN = 'phil_availability.own';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
        private readonly CurrentPerson $person,
        private readonly ResourcePeople $people,
        private readonly string $managerRole,
        private readonly bool $selfService,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute || (self::OWN === $attribute && (null === $subject || \is_string($subject)));
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if ($this->decisions->decide($token, [$this->managerRole])) {
            return true;
        }

        $person = $this->person->current();

        if (self::MANAGE === $attribute || !$this->selfService || null === $person) {
            return false;
        }

        return \is_string($subject) ? $person === $this->people->personOf($subject) : [] !== $this->people->resourcesOf($person);
    }
}
