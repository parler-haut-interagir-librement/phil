<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use Phil\VerificationMarks\Contract\VerifierPolicyInterface;

/**
 * The default policy: the verifiers named in the configuration grant marks to anyone, and each organization is spoken
 * for by the members named under its key. With nothing named, nobody grants or recognizes, and only the marks the
 * library proves itself are given.
 */
final readonly class NamedVerifiers implements VerifierPolicyInterface
{
    /**
     * @param list<string>                $verifiers    the members who grant marks
     * @param array<string, list<string>> $spokespeople the members who speak for each organization, by its key, `type:id`
     */
    public function __construct(
        private array $verifiers = [],
        private array $spokespeople = [],
    ) {
    }

    public function mayGrant(string $member, SubjectRef $subject): bool
    {
        return \in_array($member, $this->verifiers, true);
    }

    public function mayRecognize(string $member, SubjectRef $organization): bool
    {
        return \in_array($member, $this->spokespeople[$organization->key()] ?? [], true);
    }
}
