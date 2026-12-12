<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Model;

use Phil\LiveStreamBundle\Domain\Exception\InvalidQuestion;
use Phil\LiveStreamBundle\Domain\Service\SimilarQuestions;
use Phil\LiveStreamBundle\Domain\ValueObject\Question;
use Phil\LiveStreamBundle\Domain\ValueObject\SimilarPair;

/**
 * The questions of a stream's stage and the moderator's decisions on them. Similar questions are proposed in pairs;
 * the moderator answers a pair together, which makes one turn of the two, or keeps them apart, and the pair is not
 * proposed again. A turn is answered as a whole.
 */
final class QuestionBoard
{
    public const int MAX_QUESTIONS = 1000;

    /** @var array<string, Question> */
    private array $questions = [];

    /** @var array<string, string> each question's turn, named after the question that opened it */
    private array $turns = [];

    /** @var list<string> the pairs kept apart, each in both orders */
    private array $apart = [];

    /** @var list<string> the turns answered */
    private array $answered = [];

    public function ask(Question $question): void
    {
        if (isset($this->questions[$question->id])) {
            throw InvalidQuestion::because(\sprintf('The question "%s" is already on the board.', $question->id));
        }

        if (self::MAX_QUESTIONS === \count($this->questions)) {
            throw InvalidQuestion::because(\sprintf('A board holds %d questions at most.', self::MAX_QUESTIONS));
        }

        $this->questions[$question->id] = $question;
        $this->turns[$question->id] = $question->id;
    }

    /**
     * The pairs of open questions in different turns, not kept apart, that reach the threshold: the closest first,
     * then in the order the questions reached the board.
     *
     * @return list<SimilarPair>
     */
    public function suggestions(SimilarQuestions $similarity): array
    {
        $open = array_filter($this->questions, fn (Question $question): bool => !$this->isAnswered($this->turns[$question->id]));
        $pairs = [];

        while ([] !== $open) {
            $first = array_shift($open);

            foreach ($open as $second) {
                if ($this->turns[$first->id] === $this->turns[$second->id] || \in_array($first->id."\n".$second->id, $this->apart, true)) {
                    continue;
                }

                $score = $similarity->score($first->text, $second->text);

                if ($score >= $similarity->threshold) {
                    $pairs[] = new SimilarPair($first, $second, $score);
                }
            }
        }

        // usort() is stable: equal scores keep the order of the board.
        usort($pairs, static fn (SimilarPair $left, SimilarPair $right): int => $right->score <=> $left->score);

        return $pairs;
    }

    /**
     * Joins the turns of two questions into one, answered once.
     */
    public function answerTogether(string $first, string $second): void
    {
        $kept = $this->turnOf($first);
        $joined = $this->turnOf($second);

        if ($kept === $joined) {
            return;
        }

        if ($this->isAnswered($kept) || $this->isAnswered($joined)) {
            throw InvalidQuestion::because('An answered question joins no other turn.');
        }

        foreach ($this->turns as $id => $turn) {
            if ($turn === $joined) {
                $this->turns[$id] = $kept;
            }
        }
    }

    /**
     * Keeps two questions in their own turns: the pair is not proposed again.
     */
    public function keepApart(string $first, string $second): void
    {
        if ($this->turnOf($first) === $this->turnOf($second)) {
            throw InvalidQuestion::because('Two questions answered together are not kept apart.');
        }

        $this->apart[] = $first."\n".$second;
        $this->apart[] = $second."\n".$first;
    }

    /**
     * Marks a question's whole turn answered.
     */
    public function markAnswered(string $id): void
    {
        $this->answered[] = $this->turnOf($id);
    }

    /**
     * The turns still to answer, in the order their first question reached the board, each with its questions in
     * that order.
     *
     * @return list<non-empty-list<Question>>
     */
    public function openTurns(): array
    {
        $turns = [];

        foreach ($this->questions as $question) {
            $turn = $this->turns[$question->id];

            if (!$this->isAnswered($turn)) {
                $turns[$turn][] = $question;
            }
        }

        return array_values($turns);
    }

    private function turnOf(string $id): string
    {
        return $this->turns[$id] ?? throw InvalidQuestion::because(\sprintf('No question "%s" on the board.', $id));
    }

    private function isAnswered(string $turn): bool
    {
        return \in_array($turn, $this->answered, true);
    }
}
