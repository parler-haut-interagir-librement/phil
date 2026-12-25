<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use Closure;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;

/**
 * The upkeep of the elections: a member's part of them given for an access request, and an erased member forgotten. The elections they created pass to the stand-in; their
 * candidacies pass to it too, each followed by the identifier of the candidacy, under its name, without their statements or their answers, keeping their state, so that
 * a published result still adds up. The ballots stay in phil/poll-bundle, which forgets its voters on its own terms.
 */
final readonly class ElectionMaintenance
{
    public const string STAND_IN = 'deleted-member';

    public const string STAND_IN_NAME = 'Former member';

    public function __construct(
        private ElectionDesk $desk,
        private string $standIn = self::STAND_IN,
        private string $standInName = self::STAND_IN_NAME,
    ) {
    }

    /**
     * What the elections hold about a member: the elections they created, their candidacies and the decisions they made,
     * without the candidate a decision was about.
     *
     * @return array{elections: list<array<string, mixed>>, candidacies: list<array<string, mixed>>, decisions: list<array<string, mixed>>}
     */
    public function export(string $member): array
    {
        $member = Identifier::member($member);
        $repository = $this->desk->repository;
        $elections = [];
        $candidacies = [];
        $decisions = [];

        foreach ($this->every(static fn (?string $after): array => $repository->createdBy($member, Identifier::MAX_PAGE, $after), static fn (Election $election): string => $election->id()) as $election) {
            $elections[] = [
                'scope' => $election->scope(),
                'title' => $election->title(),
                'description' => $election->description(),
                'questions' => $election->questions(),
                'phase' => $election->phase()->value,
                'created_at' => $election->createdAt()->format(\DATE_ATOM),
            ];
        }

        foreach ($this->every(static fn (?string $after): array => $repository->candidaciesOf($member, Identifier::MAX_PAGE, $after), static fn (Candidacy $candidacy): string => $candidacy->id()) as $candidacy) {
            $election = $repository->find($candidacy->electionId());
            $questions = $election?->questions() ?? [];
            $answers = [];

            foreach ($candidacy->answers() as $position => $answer) {
                $answers[] = ['question' => $questions[$position] ?? null, 'answer' => $answer];
            }

            $candidacies[] = [
                'election' => $election?->title(),
                'name' => $candidacy->name(),
                'statement' => $candidacy->statement(),
                'answers' => $answers,
                'state' => $candidacy->state()->value,
                'reason' => $candidacy->reason(),
                'created_at' => $candidacy->createdAt()->format(\DATE_ATOM),
                'updated_at' => $candidacy->updatedAt()->format(\DATE_ATOM),
            ];
        }

        foreach ($this->every(static fn (?string $after): array => $repository->decidedBy($member, Identifier::MAX_PAGE, $after), static fn (string $id): string => $id) as $id) {
            $title = $repository->find($id)?->title();

            foreach ($repository->decisions($id) as $decision) {
                if ($member === $decision->actor) {
                    $decisions[] = [
                        'election' => $title,
                        'kind' => $decision->kind->value,
                        'role' => $decision->role->value,
                        'note' => $decision->note,
                        'decided_at' => $decision->decidedAt->format(\DATE_ATOM),
                    ];
                }
            }
        }

        return ['elections' => $elections, 'candidacies' => $candidacies, 'decisions' => $decisions];
    }

    /**
     * Forgets an erased member; returns how many elections and candidacies changed.
     */
    public function forget(string $member): int
    {
        return $this->desk->repository->forget(Identifier::member($member), Identifier::member($this->standIn), Identifier::name($this->standInName));
    }

    /**
     * Every row of a listing, read page by page.
     *
     * @template T
     *
     * @param Closure(?string): list<T> $page
     * @param Closure(T): string        $id
     *
     * @return iterable<T>
     */
    private function every(Closure $page, Closure $id): iterable
    {
        $after = null;

        while ([] !== $rows = $page($after)) {
            yield from $rows;
            $after = $id(array_last($rows));
        }
    }
}
