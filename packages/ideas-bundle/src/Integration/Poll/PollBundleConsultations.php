<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Integration\Poll;

use DateTimeImmutable;
use Override;
use Phil\IdeasBundle\Application\Contract\ConsultationPollsInterface;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;
use Phil\Poll\BallotKind;
use Phil\PollBundle\Application\PollDraft;
use Phil\PollBundle\Application\Polls;
use Phil\PollBundle\Domain\Status\ResultsVisibility;
use Phil\PollBundle\Domain\ValueObject\PollOption;
use Phil\Resource\ResourceReference;

/**
 * The consultations as polls of phil/poll-bundle: one option per idea, labelled by its title; a single, multiple or
 * ranked ballot, named, whose results are shown once the poll is over; the subject `phil_ideas.consultation:<id>`.
 * The poll is created and closed in the name of the member who opened the consultation, since the default policy of
 * phil/poll-bundle lets only its creator manage a poll; the ideas bundle checks itself that whoever closes moderates.
 */
final readonly class PollBundleConsultations implements ConsultationPollsInterface
{
    /** The kind of the resource a consultation's poll is about. */
    public const string SUBJECT = 'phil_ideas.consultation';

    /**
     * @param string $memberKind the kind of resource the application's members are to phil/poll-bundle
     */
    public function __construct(
        private Polls $polls,
        private string $memberKind = 'user',
    ) {
    }

    #[Override]
    public function open(string $consultationId, string $openedBy, string $question, array $ideas, ConsultationBallot $ballot, ?DateTimeImmutable $closesAt): string
    {
        $options = [];

        foreach ($ideas as $id => $title) {
            $options[] = PollOption::of($id, $title);
        }

        $draft = new PollDraft(
            question: $question,
            options: $options,
            kind: match ($ballot) {
                ConsultationBallot::Single => BallotKind::Single,
                ConsultationBallot::Multiple => BallotKind::Multiple,
                ConsultationBallot::Ranked => BallotKind::Ranked,
            },
            results: ResultsVisibility::AfterClosing,
            subject: ResourceReference::of(self::SUBJECT, $consultationId),
            closesAt: $closesAt,
        );

        return $this->polls->create($draft, $this->member($openedBy))->id;
    }

    #[Override]
    public function close(string $pollId, string $openedBy): ConsultationResult
    {
        $this->polls->close($pollId, $this->member($openedBy));
        $result = $this->polls->results($pollId);
        $standings = [];

        foreach ($result->standings as $standing) {
            $standings[$standing->option] = ['score' => $standing->score, 'place' => $standing->place];
        }

        return new ConsultationResult($result->ballots, $standings);
    }

    private function member(string $member): ResourceReference
    {
        return ResourceReference::of($this->memberKind, $member);
    }
}
