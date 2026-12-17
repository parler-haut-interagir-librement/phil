<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Twig;

use Phil\VerificationMarks\Exception\VerificationMarksExceptionInterface;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Application\Contract\OrganizationNamesInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The marks beside a name, in any template:
 *
 * ```twig
 * {{ include('@PhilVerificationMarks/_marks.html.twig', {marks: verification_marks('member', author.id)}) }}
 * {% if is_automated_account('member', author.id) %}…{% endif %}
 * {{ verification_mark_organization(mark.claim) }}
 * ```
 *
 * A subject the library refuses, such as an email address, holds no mark rather than breaking the page; an organization
 * nobody names shows its key.
 */
final readonly class VerificationMarksExtension
{
    public function __construct(
        private VerificationMarks $marks,
        private ?OrganizationNamesInterface $organizations = null,
    ) {
    }

    /**
     * @return list<Mark>
     */
    #[AsTwigFunction(name: 'verification_marks')]
    public function marksOf(string $type, string $id): array
    {
        $subject = $this->subject($type, $id);

        return $subject instanceof SubjectRef ? $this->marks->marksOf($subject) : [];
    }

    #[AsTwigFunction(name: 'is_automated_account')]
    public function isAutomated(string $type, string $id): bool
    {
        $subject = $this->subject($type, $id);

        return $subject instanceof SubjectRef && $this->marks->isAutomated($subject);
    }

    /**
     * The name of the organization of a membership mark, from its key, or the key when no name is known.
     */
    #[AsTwigFunction(name: 'verification_mark_organization')]
    public function organizationName(string $organization): string
    {
        if (!$this->organizations instanceof OrganizationNamesInterface) {
            return $organization;
        }

        try {
            return $this->organizations->nameOf(SubjectRef::fromKey($organization)) ?? $organization;
        } catch (VerificationMarksExceptionInterface) {
            return $organization;
        }
    }

    private function subject(string $type, string $id): ?SubjectRef
    {
        try {
            return new SubjectRef($type, $id);
        } catch (VerificationMarksExceptionInterface) {
            return null;
        }
    }
}
