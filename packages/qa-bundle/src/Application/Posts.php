<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use DateTimeImmutable;
use Phil\QaBundle\Application\Contract\InteractionsInterface;
use Phil\QaBundle\Application\Contract\QaPolicyInterface;
use Phil\QaBundle\Application\Contract\RecognitionsInterface;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Enum\QaAction;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Exception\AnswerNotFound;
use Phil\QaBundle\Domain\Exception\QuestionNotFound;
use Phil\QaBundle\Domain\Identifier;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\Ranking\Ranker;
use Phil\Ranking\Sort;

/**
 * What the services share: finding the posts, the rights of a member over them, the Hot key and the recognitions of a
 * post's votes. It holds no state between calls.
 *
 * @internal
 */
final readonly class Posts
{
    /** The votes read and removed in one write when a post goes. */
    public const int VOTE_BATCH = 500;

    public function __construct(
        public QuestionRepositoryInterface $repository,
        public QaPolicyInterface $policy,
        public RecognitionsInterface $recognitions,
        private Ranker $ranker,
        public InteractionsInterface $interactions = new AllInteractions(),
    ) {
    }

    public static function subject(PostKind $kind, string $id): string
    {
        return 'qa:'.$kind->value.':'.$id;
    }

    public function question(string $id): Question
    {
        return $this->repository->find(Identifier::id($id, 'question')) ?? throw QuestionNotFound::of($id);
    }

    public function answer(string $id): Answer
    {
        return $this->repository->findAnswer(Identifier::id($id, 'answer')) ?? throw AnswerNotFound::of($id);
    }

    /**
     * @throws ActionNotAllowed when the policy refuses the member the action in the section
     */
    public function allow(QaAction $action, string $member, string $section): void
    {
        $refusal = $this->policy->refusal($action, $member, $section);

        if (null !== $refusal) {
            throw ActionNotAllowed::because($refusal);
        }
    }

    /**
     * @throws ActionNotAllowed when the member neither wrote the post nor moderates the section
     */
    public function authorOrModerator(string $author, string $member, string $section, string $what): void
    {
        if ($author !== $member && !$this->policy->moderates($member, $section)) {
            throw ActionNotAllowed::because(\sprintf('Only its author or a moderator %s.', $what));
        }
    }

    /**
     * @throws ActionNotAllowed when the member does not moderate the section
     */
    public function moderator(string $member, string $section, string $what): void
    {
        if (!$this->policy->moderates($member, $section)) {
            throw ActionNotAllowed::because(\sprintf('Only a moderator %s.', $what));
        }
    }

    /**
     * Computes the Hot key of the question again, at the instant given.
     */
    public function rekey(Question $question, DateTimeImmutable $now): void
    {
        $entry = $question->entry();
        $question->rekey($this->ranker->key(Sort::Hot, $entry, $now), $now, $this->ranker->refreshUntil($entry));
    }

    /**
     * Removes every vote on a post, batch after batch, withdrawing the recognition each gave its author.
     */
    public function dropVotes(PostKind $kind, string $postId, string $author): void
    {
        $reason = PostKind::Question === $kind ? RecognitionReason::QuestionUpvoted : RecognitionReason::AnswerUpvoted;
        $subject = self::subject($kind, $postId);

        while ([] !== $votes = $this->repository->votesOn($postId, self::VOTE_BATCH)) {
            foreach ($votes as $vote) {
                if ($vote->voter() !== $author) {
                    $this->recognitions->withdraw($reason, $vote->voter(), $author, $subject);
                }
            }

            $this->repository->removeVotes($votes);
        }
    }

    /**
     * Withdraws the recognition the accepted answer of the question gave its author, when there is one.
     */
    public function withdrawAcceptance(Question $question, Answer $answer): void
    {
        $by = $question->acceptedBy();

        if (null !== $by && $by !== $answer->author()) {
            $this->recognitions->withdraw(RecognitionReason::AnswerAccepted, $by, $answer->author(), self::subject(PostKind::Answer, $answer->id()));
        }
    }
}
