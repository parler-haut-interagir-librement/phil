<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Enum\QaAction;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Exception\PostNotFound;
use Phil\QaBundle\Domain\Exception\VoteRefused;
use Phil\QaBundle\Domain\Identifier;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;
use Psr\Clock\ClockInterface;

/**
 * Votes for questions and answers: one per member and post, never against, never for one's own post. A vote
 * recognizes the author of the post; taking it back withdraws exactly that. The count on the post is read again from
 * the votes after each change, so that two votes at once never lose one. The service holds no state between calls.
 */
final readonly class Votes
{
    public function __construct(
        private Posts $posts,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Votes for a question or an answer; false when the member had voted for it already.
     *
     * @throws ActionNotAllowed when the policy refuses the member a vote in the section, or a block stands between
     *                          them and the author of the post
     * @throws VoteRefused      for the member's own post
     * @throws PostNotFound     when no question or answer goes by the identifier
     */
    public function vote(string $postId, string $voter): bool
    {
        [$question, $answer] = $this->post($postId);
        $voter = Identifier::member($voter);
        $this->posts->allow(QaAction::Vote, $voter, $question->section());
        $kind = $answer instanceof Answer ? PostKind::Answer : PostKind::Question;
        $author = $answer?->author() ?? $question->author();

        if ($author === $voter) {
            throw VoteRefused::because('A member never votes for their own post.');
        }

        if (!$this->posts->interactions->mayVote($voter, $author)) {
            throw ActionNotAllowed::because('The member may not vote for this post.');
        }

        $id = $answer?->id() ?? $question->id();

        if ($this->posts->repository->vote($id, $voter) instanceof Vote) {
            return false;
        }

        $now = $this->clock->now();
        $this->posts->repository->saveVote(new Vote($id, $kind, $question->id(), $voter, $now));
        $this->recount($question, $answer, $id);
        $this->posts->recognitions->grant($this->reason($kind), $voter, $author, Posts::subject($kind, $id));

        return true;
    }

    /**
     * Takes back a vote; false when the member had not voted for the post.
     */
    public function unvote(string $postId, string $voter): bool
    {
        [$question, $answer] = $this->post($postId);
        $voter = Identifier::member($voter);
        $id = $answer?->id() ?? $question->id();
        $vote = $this->posts->repository->vote($id, $voter);

        if (!$vote instanceof Vote) {
            return false;
        }

        $kind = $vote->postKind();
        $this->posts->repository->removeVotes([$vote]);
        $this->recount($question, $answer, $id);
        $this->posts->recognitions->withdraw($this->reason($kind), $voter, $answer?->author() ?? $question->author(), Posts::subject($kind, $id));

        return true;
    }

    private function reason(PostKind $kind): RecognitionReason
    {
        return PostKind::Answer === $kind ? RecognitionReason::AnswerUpvoted : RecognitionReason::QuestionUpvoted;
    }

    /**
     * The question, and the answer when the identifier names one.
     *
     * @return array{Question, ?Answer}
     */
    private function post(string $postId): array
    {
        $postId = Identifier::id($postId, 'post');
        $question = $this->posts->repository->find($postId);

        if ($question instanceof Question) {
            return [$question, null];
        }

        $answer = $this->posts->repository->findAnswer($postId) ?? throw PostNotFound::of($postId);

        return [$this->posts->question($answer->questionId()), $answer];
    }

    private function recount(Question $question, ?Answer $answer, string $id): void
    {
        $count = $this->posts->repository->countVotes($id);

        if ($answer instanceof Answer) {
            $answer->countVotes($count);
            $this->posts->repository->saveAnswer($answer);

            return;
        }

        $question->countVotes($count);
        $this->posts->rekey($question, $this->clock->now());
        $this->posts->repository->save($question);
    }
}
