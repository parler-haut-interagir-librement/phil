<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

use Closure;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\AttemptItem;
use Phil\Assessment\Attempt\ItemTry;
use Phil\Assessment\Attempt\ManualMark;
use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Score\Fraction;
use Phil\Assessment\Score\Step;

/**
 * Marks an attempt with the versions of the questions it showed and the behaviour it started with, the same way every
 * time, each mark explained step by step:
 *
 * - deferred: the points times the share the answer earns;
 * - certainty-based: the points times the share times the factor of a right answer at that certainty, plus the points
 *   times the share missed times the factor of a wrong one;
 * - interactive: for each try, the points times its share minus the penalty times the tries before it, never below
 *   zero; the best try counts;
 * - by hand: the mark the person gave, or no mark yet.
 *
 * A question left unanswered gets zero. Each product is rounded half away from zero to the millionth.
 */
final readonly class Grader
{
    public function __construct(
        private QuestionRepository $questions,
    ) {
    }

    /**
     * @throws UnknownQuestion when the bank lost a version the attempt showed
     */
    public function grade(Attempt $attempt): AttemptResult
    {
        $items = [];
        $total = Decimal::zero();
        $maximum = Decimal::zero();
        $pending = false;

        foreach ($attempt->items as $position => $item) {
            $question = $this->questions->find($item->question, $item->version) ?? throw UnknownQuestion::named($item->question, $item->version);
            $result = $this->item($attempt, $position, $item, $question);
            $items[] = $result;
            $maximum = $maximum->plus($result->maximum);

            if (!$result->mark instanceof Decimal) {
                $pending = true;
            } else {
                $total = $total->plus($result->mark);
            }
        }

        $passed = !$attempt->passMark instanceof Decimal || $pending ? null : !$total->isLessThan($attempt->passMark);

        return new AttemptResult($attempt->id, $items, $total, $maximum, $pending, $passed, $attempt->endReason);
    }

    /**
     * The credit of the last answer recorded for a question, as a screen shows it after a try.
     */
    public function credit(AttemptItem $item, Question $question): ?Credit
    {
        $last = $item->lastTry();

        return $last instanceof ItemTry ? $question->interaction->score($last->answer) : null;
    }

    private function item(Attempt $attempt, int $position, AttemptItem $item, Question $question): ItemResult
    {
        $behaviour = $attempt->behaviour;
        $maximum = $item->points->timesInt($question->type()->isMarkedByHand() ? 1 : $behaviour->maximumFactor());
        $result = static fn (?Decimal $mark, array $steps, bool $answered = true): ItemResult => new ItemResult($position, $item->question, $item->version, $mark, $maximum, $steps, $answered);

        if ($item->manual instanceof ManualMark) {
            return $result($item->manual->mark, [new Step('manual.marked', ['mark' => $item->manual->mark->toString(), 'of' => $maximum->toString()])]);
        }

        if ([] === $item->tries) {
            return $result(Decimal::zero(), [new Step('unanswered')], false);
        }

        if ($question->type()->isMarkedByHand()) {
            return $result(null, Credit::pending()->steps);
        }

        if ($behaviour->isInteractive()) {
            return $this->interactive($item, $question, $behaviour->penalty, $result);
        }

        $try = $item->tries[\count($item->tries) - 1];
        $credit = $question->interaction->score($try->answer);
        $share = $credit->share ?? Fraction::zero();

        if (null === $try->certainty) {
            $mark = $item->points->times($share);

            return $result($mark, [...$credit->steps, new Step('mark', ['mark' => $mark->toString(), 'of' => $maximum->toString()])]);
        }

        // The share earned at the factor of a right answer and the share missed at the factor of a wrong one, as one
        // ratio, so that the mark is rounded once.
        $weighed = $share->numerator * $try->certainty->rightFactor() + ($share->denominator - $share->numerator) * $try->certainty->wrongFactor();
        $mark = $item->points->timesRatio($weighed, $share->denominator);

        return $result($mark, [
            ...$credit->steps,
            new Step('certainty', ['level' => $try->certainty->value, 'right' => $try->certainty->rightFactor(), 'wrong' => $try->certainty->wrongFactor()]),
            new Step('mark', ['mark' => $mark->toString(), 'of' => $maximum->toString()]),
        ]);
    }

    /**
     * @param Closure(?Decimal, list<Step>): ItemResult $result
     */
    private function interactive(AttemptItem $item, Question $question, Decimal $penaltyShare, Closure $result): ItemResult
    {
        $penalty = $item->points->timesDecimal($penaltyShare);
        $best = Decimal::zero();
        $bestSteps = [];

        foreach ($item->tries as $index => $try) {
            $credit = $question->interaction->score($try->answer);
            $mark = $item->points->times($credit->share ?? Fraction::zero())->minus($penalty->timesInt($index))->max(Decimal::zero());

            if ([] === $bestSteps || $mark->isGreaterThan($best)) {
                $best = $mark;
                $bestSteps = [...$credit->steps, new Step('interactive.try', ['try' => $index + 1, 'penalty' => $penalty->timesInt($index)->toString()])];
            }
        }

        return $result($best, [...$bestSteps, new Step('mark', ['mark' => $best->toString(), 'of' => $item->points->toString()])]);
    }
}
