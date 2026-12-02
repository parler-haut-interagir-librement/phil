<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Domain\Enum\AnswerSort;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Exception\QuestionNotFound;
use Phil\QaBundle\Domain\Identifier;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\Ranking\Entry;
use Phil\Ranking\Ranker;
use Phil\Ranking\Sort;
use Psr\Clock\ClockInterface;

/**
 * What the pages read: the questions of a section in an order, the page of a question with its answers sorted, and
 * the posts a member voted for. Reading changes nothing. The service holds no state between calls.
 */
final readonly class QaPages
{
    public function __construct(
        private QuestionRepositoryInterface $repository,
        private Ranker $ranker,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<Question>
     */
    public function questions(string $section, QuestionSort $sort = QuestionSort::Hot, int $limit = 30, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        return $this->repository->list(Identifier::section($section), $sort, $limit, $offset);
    }

    /**
     * The page of a question, its accepted answer apart and the others in order: by votes with the Best sort of
     * phil/ranking, the newest or the oldest first.
     *
     * @throws QuestionNotFound
     */
    public function page(string $questionId, AnswerSort $sort = AnswerSort::Votes): QuestionPage
    {
        $question = $this->repository->find(Identifier::id($questionId, 'question')) ?? throw QuestionNotFound::of($questionId);
        $accepted = null;
        $others = [];

        foreach ($this->repository->answersTo($question->id(), Answers::MAX_PER_QUESTION) as $answer) {
            if ($answer->id() === $question->acceptedAnswerId()) {
                $accepted = $answer;
            } else {
                $others[$answer->id()] = $answer;
            }
        }

        return new QuestionPage($question, $accepted, $this->sort($others, $sort));
    }

    /**
     * Which posts of the page the member voted for, to show their votes.
     *
     * @return list<string>
     */
    public function votedBy(string $voter, QuestionPage $page): array
    {
        return $this->repository->votedAmong(Identifier::member($voter), $page->postIds());
    }

    /**
     * @param array<string, Answer> $answers by identifier
     *
     * @return list<Answer>
     */
    private function sort(array $answers, AnswerSort $sort): array
    {
        if (AnswerSort::Votes !== $sort) {
            $newest = AnswerSort::Newest === $sort;
            uasort($answers, static fn (Answer $a, Answer $b): int => $newest
                ? [$b->createdAt(), $b->id()] <=> [$a->createdAt(), $a->id()]
                : [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

            return array_values($answers);
        }

        $sorted = [];

        foreach ($this->ranker->rank(Sort::Best, array_map(static fn (Answer $answer): Entry => $answer->entry(), $answers), $this->clock->now()) as $ranked) {
            $sorted[] = $answers[$ranked->entry->id];
        }

        return $sorted;
    }
}
