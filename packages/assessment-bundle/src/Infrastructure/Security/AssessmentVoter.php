<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Security;

use Override;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Definition\Assessment;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Who may do what:
 *
 * - `phil_assessment.take` an assessment: a person signed in, with the role of the configuration when there is one;
 * - `phil_assessment.answer` an attempt: its person, only;
 * - `phil_assessment.view_results` of an attempt: its person once it ended, or a marker;
 * - `phil_assessment.grade`: a marker, with the role `ROLE_ASSESSMENT_GRADER` unless the configuration names another;
 * - `phil_assessment.manage` the bank: a manager, with the role `ROLE_ASSESSMENT_MANAGER` unless the configuration names
 *   another.
 *
 * @extends Voter<string, Assessment|Attempt|null>
 */
final class AssessmentVoter extends Voter
{
    public const string TAKE = 'phil_assessment.take';

    public const string ANSWER = 'phil_assessment.answer';

    public const string VIEW_RESULTS = 'phil_assessment.view_results';

    public const string GRADE = 'phil_assessment.grade';

    public const string MANAGE = 'phil_assessment.manage';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
        private readonly ?string $takeRole,
        private readonly string $graderRole,
        private readonly string $managerRole,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::TAKE => $subject instanceof Assessment,
            self::ANSWER, self::VIEW_RESULTS => $subject instanceof Attempt,
            self::GRADE, self::MANAGE => null === $subject || $subject instanceof Assessment,
            default => false,
        };
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $person = $token->getUserIdentifier();

        if ('' === $person) {
            return false;
        }

        return match ($attribute) {
            self::TAKE => null === $this->takeRole || $this->decisions->decide($token, [$this->takeRole]),
            self::ANSWER => $subject instanceof Attempt && $subject->person === $person,
            self::VIEW_RESULTS => $subject instanceof Attempt && (($subject->person === $person && $subject->isEnded()) || $this->decisions->decide($token, [$this->graderRole])),
            self::GRADE => $this->decisions->decide($token, [$this->graderRole]),
            default => $this->decisions->decide($token, [$this->managerRole]),
        };
    }
}
