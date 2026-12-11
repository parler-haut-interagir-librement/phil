<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application\View;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Grading\AttemptResult;
use Psr\Clock\ClockInterface;

/**
 * Builds what the screens show of an attempt. The expected answers and the feedback of a question are given only once
 * its answer is final — the attempt ended, or in interactive mode its tries used or a try right —; before that a
 * question carries its options, in the order of the attempt's seed, and the credit of its last try in interactive mode.
 */
final readonly class AttemptPresenter
{
    public function __construct(
        private QuestionRepository $questions,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<int, string> $refused the reason of each answer refused, by position
     *
     * @throws UnknownQuestion when the bank lost a version the attempt showed
     */
    public function present(Attempt $attempt, string $title, array $refused = [], ?AttemptResult $result = null): AttemptView
    {
        $items = [];
        $shown = [];

        foreach ($attempt->items as $position => $item) {
            $question = $this->questions->find($item->question, $item->version) ?? throw UnknownQuestion::named($item->question, $item->version);
            $last = $item->lastTry();
            $triesLeft = $attempt->isEnded() ? 0 : $attempt->triesLeft($position, $question);
            $final = $attempt->isEnded() || ($attempt->behaviour->isInteractive() && 0 === $triesLeft);
            $stimulus = null;

            if (null !== $item->stimulus && null !== $item->stimulusVersion && !\in_array($item->stimulus, $shown, true)) {
                $found = $this->questions->findStimulus($item->stimulus, $item->stimulusVersion) ?? throw UnknownQuestion::stimulus($item->stimulus, $item->stimulusVersion);
                $stimulus = ['title' => $found->title, 'text' => $found->text];
                $shown[] = $item->stimulus;
            }

            $feedback = null;

            if (null !== $last && ($final || $attempt->behaviour->isInteractive())) {
                $credit = $question->interaction->score($last->answer);
                $feedback = [
                    'full' => $credit->isFull(),
                    'share' => $credit->share?->toString() ?? 'pending',
                    'steps' => $credit->steps,
                    'text' => $final ? $question->feedback : '',
                ];
            }

            $items[] = new ItemView(
                $position,
                $question->id,
                $question->version,
                $question->type()->value,
                $question->stem,
                $item->points->toString(),
                $question->interaction->presentation($attempt->seedFor($question->id)),
                $stimulus,
                $last?->answer->value,
                $last?->certainty?->value,
                $attempt->behaviour->certainty && !$question->type()->isMarkedByHand(),
                \count($item->tries),
                $triesLeft,
                $final,
                $feedback,
                $final ? $question->interaction->solution() : null,
                $refused[$position] ?? null,
            );
        }

        return new AttemptView($attempt, $title, $items, $attempt->isEnded() ? null : $attempt->secondsLeft($this->clock->now()), $result);
    }
}
