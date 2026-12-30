<?php

declare(strict_types=1);

namespace Phil\PollBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PollBundle\Domain\Contract\CreatorPolls;
use Phil\PollBundle\Domain\Contract\VoterRecords;
use Phil\PollBundle\Domain\Model\Participation;
use Phil\PollBundle\Domain\Model\Poll;
use Phil\PollBundle\Domain\Model\Vote;
use Phil\PollBundle\Domain\Repository\PollRepository;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\Resource\InvalidResource;
use Phil\Resource\ResourceReference;

/**
 * The polls' part of an access or erasure request, the data subject being the member, by their reference, `user:42`, or
 * by the identifier alone, `42`, of the account kind. The export gives their named ballots, the anonymous polls they
 * took part in and the polls they created. The erasure takes them off their ballots, which still count, deletes their
 * participations and gives their polls to a stand-in. Run twice, it reports the same.
 */
final readonly class PollPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'polls';

    /** Who the polls an erased member created are given to. */
    public const string STAND_IN = 'member:deleted-member';

    public function __construct(
        private PollRepository $polls,
        private CreatorPolls $created,
        private VoterRecords $votes,
        private string $accountKind = 'user',
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $export = ['ballots' => [], 'participations' => [], 'created' => []];

        foreach ($this->members($subject) as $member) {
            foreach ($this->votes->votesOf($member) as $vote) {
                $export['ballots'][] = [
                    'poll' => $vote->poll,
                    'question' => $this->polls->get($vote->poll)?->question(),
                    'choices' => $vote->ballot()->choices,
                    'cast_at' => $vote->castAt()?->format(DateTimeInterface::ATOM),
                ];
            }

            foreach ($this->votes->participationsOf($member) as $poll) {
                $export['participations'][] = ['poll' => $poll, 'question' => $this->polls->get($poll)?->question()];
            }

            foreach ($this->created->createdBy($member) as $poll) {
                $export['created'][] = ['poll' => $poll->id, 'question' => $poll->question(), 'created_at' => $poll->createdAt()->format(DateTimeInterface::ATOM)];
            }
        }

        return array_filter($export);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->members($subject) as $member) {
            $this->votes->forgetVoter($member);
            $this->created->reassign($member, ResourceReference::fromString(self::STAND_IN));
        }

        return ErasureReport::of(self::MODULE, [
            Vote::TABLE => ErasureEffect::Anonymised,
            Participation::TABLE => ErasureEffect::Deleted,
            Poll::TABLE => ErasureEffect::Pseudonymised,
        ]);
    }

    /**
     * @return non-empty-list<ResourceReference>
     */
    private function members(DataSubject $subject): array
    {
        $members = [ResourceReference::of($this->accountKind, $subject->value)];

        try {
            $members[] = ResourceReference::fromString($subject->value);
        } catch (InvalidResource) {
        }

        return $members;
    }
}
