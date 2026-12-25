<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Model;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\CandidacyState;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;

/**
 * A member standing in an election: the name shown on the ballot, a statement, the answers to the questionnaire by the
 * position of their question, and its state. A withdrawn, disqualified or eliminated candidacy stays, with the reason
 * of its disqualification, so that the election keeps its record; a member stands once per election.
 */
final class Candidacy
{
    private string $name;

    private ?string $statement;

    /** @var array<int, string> */
    private array $answers = [];

    private CandidacyState $state = CandidacyState::Standing;

    private ?string $reason = null;

    private DateTimeImmutable $updatedAt;

    public function __construct(
        private readonly string $id,
        private readonly string $electionId,
        private string $member,
        string $name,
        ?string $statement,
        private readonly DateTimeImmutable $createdAt,
    ) {
        Identifier::id($id, 'candidacy');
        Identifier::id($electionId, 'election');
        Identifier::member($member);
        $this->name = Identifier::name($name);
        $this->statement = Identifier::optionalText($statement, 'The statement of a candidate');
        $this->updatedAt = $createdAt;
    }

    /**
     * A candidacy as the store kept it.
     *
     * @param array<int, string> $answers
     */
    public static function restore(
        string $id,
        string $electionId,
        string $member,
        string $name,
        ?string $statement,
        DateTimeImmutable $createdAt,
        array $answers,
        CandidacyState $state,
        ?string $reason,
        DateTimeImmutable $updatedAt,
    ): self {
        $candidacy = new self($id, $electionId, $member, $name, $statement, $createdAt);
        $candidacy->answers = $answers;
        $candidacy->state = $state;
        $candidacy->reason = $reason;
        $candidacy->updatedAt = $updatedAt;

        return $candidacy;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function electionId(): string
    {
        return $this->electionId;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function statement(): ?string
    {
        return $this->statement;
    }

    /**
     * The answers, by the position of their question in the election, from 0; a question left unanswered has none.
     *
     * @return array<int, string>
     */
    public function answers(): array
    {
        return $this->answers;
    }

    public function state(): CandidacyState
    {
        return $this->state;
    }

    public function isStanding(): bool
    {
        return CandidacyState::Standing === $this->state;
    }

    /**
     * Why a manager disqualified the candidacy, shown to everyone.
     */
    public function reason(): ?string
    {
        return $this->reason;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @throws ActionNotAllowed when the candidacy no longer stands
     */
    public function revise(string $name, ?string $statement, DateTimeImmutable $now): void
    {
        $this->standing('revised');
        [$this->name, $this->statement] = [Identifier::name($name), Identifier::optionalText($statement, 'The statement of a candidate')];
        $this->updatedAt = $now;
    }

    /**
     * Gives the answers, by the position of their question; a blank answer, or a question left out, removes the one
     * given before.
     *
     * @param array<mixed> $answers
     *
     * @throws ActionNotAllowed when the candidacy no longer stands
     * @throws InvalidElection  when an answer names no question, or breaks its rules
     */
    public function answer(array $answers, int $questions, DateTimeImmutable $now): void
    {
        $this->standing('answered');
        $kept = [];

        foreach ($answers as $position => $answer) {
            if (!\is_int($position) || $position < 0 || $position >= $questions || !\is_string($answer)) {
                throw InvalidElection::because(\sprintf('An answer is a text given by the position of its question, from 0 to %d.', $questions - 1));
            }

            $answer = Identifier::optionalText($answer, 'An answer');

            if (null !== $answer) {
                $kept[$position] = $answer;
            }
        }

        ksort($kept);
        $this->answers = $kept;
        $this->updatedAt = $now;
    }

    /**
     * @throws ActionNotAllowed when the candidacy no longer stands
     */
    public function withdraw(DateTimeImmutable $now): void
    {
        $this->standing('withdrawn');
        $this->state = CandidacyState::Withdrawn;
        $this->updatedAt = $now;
    }

    /**
     * @throws ActionNotAllowed when the candidacy no longer stands
     * @throws InvalidElection  when the reason is blank or too long
     */
    public function disqualify(string $reason, DateTimeImmutable $now): void
    {
        $this->standing('disqualified');
        $this->reason = Identifier::text($reason, 'The reason of a disqualification');
        $this->state = CandidacyState::Disqualified;
        $this->updatedAt = $now;
    }

    /**
     * Takes the candidacy off the ballot: the primary did not keep it among the finalists.
     *
     * @throws ActionNotAllowed when the candidacy no longer stands
     */
    public function eliminate(DateTimeImmutable $now): void
    {
        $this->standing('eliminated');
        $this->state = CandidacyState::Eliminated;
        $this->updatedAt = $now;
    }

    /**
     * Forgets the erased member of the candidacy: it passes to a stand-in of its own, under the stand-in's name, without its
     * statement or its answers; its state stays, so that a published result keeps its count.
     */
    public function forget(string $member, string $standIn, string $standInName): bool
    {
        if ($this->member !== $member) {
            return false;
        }

        [$this->member, $this->name] = [Identifier::candidateStandIn($standIn, $this->id), Identifier::name($standInName)];
        $this->statement = null;
        $this->answers = [];

        return true;
    }

    private function standing(string $what): void
    {
        if (!$this->isStanding()) {
            throw ActionNotAllowed::because(\sprintf('A candidacy that no longer stands cannot be %s.', $what));
        }
    }
}
