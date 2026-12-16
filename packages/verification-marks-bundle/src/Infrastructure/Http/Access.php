<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Http;

use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Application\Contract\MemberDirectoryInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Who uses the pages: the member signed in, and their own subject of the configured type. A refusal is Symfony
 * Security's: a visitor is sent to sign in.
 */
final readonly class Access
{
    public function __construct(
        private MemberDirectoryInterface $members,
        private string $subjectType = 'member',
    ) {
    }

    /**
     * @throws AccessDeniedException when nobody is signed in
     */
    public function member(): string
    {
        return $this->members->current() ?? throw new AccessDeniedException();
    }

    /**
     * The subject the marks of the member signed in are given to.
     *
     * @throws AccessDeniedException when nobody is signed in, or their identifier is none the library takes
     */
    public function subject(): SubjectRef
    {
        return $this->subjectOf($this->member()) ?? throw new AccessDeniedException();
    }

    /**
     * The subject of a member a verifier named, or null when the directory knows nobody by that name.
     */
    public function named(string $entered): ?SubjectRef
    {
        $member = $this->members->find($entered);

        return null === $member ? null : $this->subjectOf($member);
    }

    private function subjectOf(string $member): ?SubjectRef
    {
        try {
            return new SubjectRef($this->subjectType, $member);
        } catch (InvalidMark) {
            return null;
        }
    }
}
