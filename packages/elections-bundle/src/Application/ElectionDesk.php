<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use Phil\ElectionsBundle\Application\Contract\ElectionPolicyInterface;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\CandidacyNotFound;
use Phil\ElectionsBundle\Domain\Exception\ElectionChanged;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\Resource\ResourceReference;

/**
 * What the services of the bundle share: the store, the policy, the reading of an election or a candidacy, the checks
 * of who manages and who scrutinizes, and the writes that fail with `ElectionChanged` when the election changed.
 *
 * @internal
 */
final readonly class ElectionDesk
{
    public function __construct(
        public ElectionRepository $repository,
        public ElectionPolicyInterface $policy,
        private string $memberKind = 'member',
    ) {
    }

    /**
     * @throws ElectionNotFound
     */
    public function election(string $id): Election
    {
        return $this->repository->find(Identifier::id($id, 'election')) ?? throw ElectionNotFound::withId($id);
    }

    /**
     * @throws CandidacyNotFound
     */
    public function candidacy(string $id): Candidacy
    {
        return $this->repository->candidacy(Identifier::id($id, 'candidacy')) ?? throw CandidacyNotFound::withId($id);
    }

    /**
     * Whether the member manages the election: the policy says so, and they never stood in it.
     */
    public function manages(string $member, Election $election): bool
    {
        return $this->policy->mayManage($member, $election->scope()) && !$this->hasStood($member, $election);
    }

    /**
     * Whether the member scrutinizes the election: the policy says so, and they never stood in it.
     */
    public function scrutinizes(string $member, Election $election): bool
    {
        return $this->policy->mayScrutinize($member, $election) && !$this->hasStood($member, $election);
    }

    /**
     * @throws ActionNotAllowed
     */
    public function manager(string $member, Election $election, string $what): void
    {
        if (!$this->manages($member, $election)) {
            throw ActionNotAllowed::because(\sprintf('Only a manager of the election who does not stand in it %s.', $what));
        }
    }

    /**
     * @throws ActionNotAllowed
     */
    public function scrutineer(string $member, Election $election, string $what): void
    {
        if (!$this->scrutinizes($member, $election)) {
            throw ActionNotAllowed::because(\sprintf('Only a scrutineer of the election who does not stand in it %s.', $what));
        }
    }

    /**
     * Writes the election, and the candidacies given with it in the same write.
     *
     * @throws ElectionChanged
     */
    public function save(Election $election, Candidacy ...$candidacies): void
    {
        if (!$this->repository->updateCandidacies($election, ...$candidacies)) {
            throw ElectionChanged::withId($election->id());
        }
    }

    /**
     * The member as phil/poll-bundle names a voter.
     */
    public function voter(string $member): ResourceReference
    {
        return ResourceReference::of($this->memberKind, $member);
    }

    /**
     * The member a voter of phil/poll-bundle is, `null` when the voter is not a member.
     */
    public function memberOf(ResourceReference $voter): ?string
    {
        return $this->memberKind === $voter->key ? $voter->id : null;
    }

    private function hasStood(string $member, Election $election): bool
    {
        return $this->repository->candidacyOf($election->id(), $member) instanceof Candidacy;
    }
}
