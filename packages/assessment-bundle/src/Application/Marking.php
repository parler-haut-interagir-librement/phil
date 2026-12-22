<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\ManualMark;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Exception\AttemptRefused;
use Phil\Assessment\Exception\InvalidDecimal;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Grading\AttemptResult;
use Phil\Assessment\Grading\Grader;
use Phil\Assessment\Grading\ItemStatistics;
use Phil\Assessment\Grading\QuestionStatistics;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Score\Decimal;
use Phil\AssessmentBundle\Application\Exception\AssessmentRefused;
use Phil\AssessmentBundle\Domain\Repository\AttemptRepository;
use Psr\Clock\ClockInterface;

/**
 * The marks: each attempt marked by the library's grader, the essays marked by hand by a person, and the statistics of
 * the questions of an assessment read from its ended attempts.
 */
final readonly class Marking
{
    public function __construct(
        private AttemptRepository $attempts,
        private QuestionRepository $questions,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws UnknownQuestion when the bank lost a version the attempt showed
     */
    public function grade(Attempt $attempt): AttemptResult
    {
        return new Grader($this->questions)->grade($attempt);
    }

    /**
     * Gives the essay at a position its mark, written as a decimal, with the marker's comment.
     *
     * @throws AttemptRefused    when the attempt is open, the question is not an essay, or the mark is out of range
     * @throws AssessmentRefused when other requests kept changing the attempt
     */
    public function mark(string $attemptId, int $position, string $mark, string $comment, string $marker): Attempt
    {
        try {
            $value = Decimal::of(strtr(trim($mark), ',', '.'));
        } catch (InvalidDecimal) {
            throw AttemptRefused::because(AttemptRefused::MARK_OUT_OF_RANGE);
        }

        for ($write = 1; $write <= 3; ++$write) {
            $stored = $this->attempts->find($attemptId) ?? throw new AssessmentRefused(AssessmentRefused::BUSY);
            $item = $stored->attempt->item($position);
            $question = $this->questions->find($item->question, $item->version) ?? throw UnknownQuestion::named($item->question, $item->version);
            $marked = $stored->attempt->mark($position, $question, new ManualMark($value, $marker, $this->clock->now(), $comment));

            if ($this->attempts->update($marked, $stored->revision)) {
                return $marked;
            }
        }

        throw new AssessmentRefused(AssessmentRefused::BUSY);
    }

    /**
     * The ended attempts of an assessment with their results, the latest first.
     *
     * @return list<array{attempt: Attempt, result: AttemptResult}>
     */
    public function ended(Assessment $assessment): array
    {
        $attempts = $this->attempts->ended($assessment->id);
        $grader = new Grader($this->shown($attempts));

        return array_map(static fn (Attempt $attempt): array => ['attempt' => $attempt, 'result' => $grader->grade($attempt)], $attempts);
    }

    /**
     * @param list<array{attempt: Attempt, result: AttemptResult}> $ended
     *
     * @return list<QuestionStatistics>
     */
    public function statistics(array $ended): array
    {
        return ItemStatistics::of(array_filter(array_map(static fn (array $row): AttemptResult => $row['result'], $ended), static fn (AttemptResult $result): bool => !$result->pending));
    }

    /**
     * The versions the attempts showed, each read once however many attempts showed it: a version never changes.
     *
     * @param list<Attempt> $attempts
     */
    private function shown(array $attempts): InMemoryQuestionRepository
    {
        $shown = new InMemoryQuestionRepository();

        foreach ($attempts as $attempt) {
            foreach ($attempt->items as $item) {
                if ($shown->find($item->question, $item->version) instanceof Question) {
                    continue;
                }

                $question = $this->questions->find($item->question, $item->version);

                if ($question instanceof Question) {
                    $shown->add($question);
                }
            }
        }

        return $shown;
    }
}
