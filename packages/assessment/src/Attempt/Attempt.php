<?php

declare(strict_types=1);

namespace Phil\Assessment\Attempt;

use DateInterval;
use DateTimeImmutable;
use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Definition\Certainty;
use Phil\Assessment\Exception\AttemptRefused;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Score\Decimal;

/**
 * One person's attempt at an assessment. It keeps what it started with — the version of each question and of each
 * stimulus, the points, the behaviour, the pass mark, the tries and the deadline with the person's accommodation —, so
 * that correcting the bank or the assessment afterwards never changes it. It records the answers until it ends, and
 * keeps why it ended. The deadline is the server's: an answer recorded after it, beyond the grace given for the
 * network, is refused.
 */
final readonly class Attempt
{
    /**
     * @param list<AttemptItem> $items
     */
    public function __construct(
        public string $id,
        public string $assessment,
        public string $person,
        public DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $deadline,
        public Behaviour $behaviour,
        public int $triesAllowed,
        public array $items,
        public ?Decimal $passMark = null,
        public ?DateTimeImmutable $endedAt = null,
        public ?EndReason $endReason = null,
    ) {
        if ('' === $id || \strlen($id) > 64 || '' === $person || \strlen($person) > Accommodation::MAX_PERSON) {
            throw InvalidQuestion::because('An attempt has an identifier of 1 to 64 bytes and a person of 1 to 191 bytes.');
        }

        if ([] === $items || $triesAllowed < 1) {
            throw InvalidQuestion::because('An attempt holds one question at least and allows one try at least.');
        }

        if ((!$endedAt instanceof DateTimeImmutable) !== (!$endReason instanceof EndReason)) {
            throw InvalidQuestion::because('An attempt that ended has both the instant and the reason of its end.');
        }
    }

    /**
     * Starts an attempt on the latest version of each question and of its stimulus.
     *
     * @throws UnknownQuestion when the bank lacks a question or a stimulus of the assessment
     */
    public static function start(string $id, Assessment $assessment, QuestionRepository $bank, string $person, ?Accommodation $accommodation, DateTimeImmutable $now): self
    {
        $items = [];

        foreach ($assessment->items as $item) {
            $question = $bank->latest($item->question) ?? throw UnknownQuestion::named($item->question);
            $stimulus = null === $question->stimulus ? null : ($bank->latestStimulus($question->stimulus) ?? throw UnknownQuestion::stimulus($question->stimulus));
            $items[] = new AttemptItem($question->id, $question->version, $item->points, $stimulus?->id, $stimulus?->version);
        }

        $deadline = null === $assessment->timeLimit
            ? null
            : $now->add(new DateInterval(\sprintf('PT%dS', $assessment->timeLimit + ($accommodation->extraSeconds ?? 0))));

        return new self($id, $assessment->id, $person, $now, $deadline, $assessment->behaviour, $assessment->behaviour->triesFor($accommodation), $items, $assessment->passMark);
    }

    /**
     * The seed of a question in this attempt, for its draw and the order of its items: the attempt's identifier with
     * the question's, so that two questions whose choices share identifiers are not drawn and ordered alike.
     */
    public function seedFor(string $question): string
    {
        return $this->id."\0".$question;
    }

    public function isEnded(): bool
    {
        return $this->endReason instanceof EndReason;
    }

    /**
     * Whether the deadline has passed, beyond the grace.
     */
    public function isPastDeadline(DateTimeImmutable $now, int $graceSeconds = 0): bool
    {
        return $this->deadline instanceof DateTimeImmutable && $now > $this->deadline->add(new DateInterval(\sprintf('PT%dS', $graceSeconds)));
    }

    /**
     * The seconds left before the deadline, zero once it has passed, null without a time limit.
     */
    public function secondsLeft(DateTimeImmutable $now): ?int
    {
        return $this->deadline instanceof DateTimeImmutable ? max(0, $this->deadline->getTimestamp() - $now->getTimestamp()) : null;
    }

    /**
     * Records an answer to the question at a position, counted from 0: in deferred mode it replaces the one recorded;
     * in interactive mode it is the next try, refused once the tries are used or a try got all the points.
     *
     * @throws AttemptRefused when the attempt ended, the deadline passed, the tries are used, or the certainty is
     *                        missing or not used
     */
    public function record(int $position, Question $question, Answer $answer, DateTimeImmutable $now, ?Certainty $certainty = null, int $graceSeconds = 0): self
    {
        $item = $this->openItem($position, $question, $now, $graceSeconds);
        $asksCertainty = $this->behaviour->certainty && !$question->type()->isMarkedByHand();

        if ($asksCertainty && !$certainty instanceof Certainty) {
            throw AttemptRefused::because(AttemptRefused::CERTAINTY_REQUIRED);
        }

        if (!$asksCertainty && $certainty instanceof Certainty) {
            throw AttemptRefused::because(AttemptRefused::CERTAINTY_NOT_USED);
        }

        $try = new ItemTry($answer, $now, $certainty);

        if (!$this->behaviour->isInteractive()) {
            return $this->withItem($position, $item->withOnlyTry($try));
        }

        $last = $item->lastTry();

        if (\count($item->tries) >= $this->triesAllowed || ($last instanceof ItemTry && $question->interaction->score($last->answer)->isFull())) {
            throw AttemptRefused::because(AttemptRefused::NO_TRIES_LEFT);
        }

        return $this->withItem($position, $item->withTry($try));
    }

    /**
     * The tries left for the question at a position: none once a try got all the points.
     */
    public function triesLeft(int $position, Question $question): int
    {
        $item = $this->item($position);
        $last = $item->lastTry();

        if ($last instanceof ItemTry && $this->behaviour->isInteractive() && $question->interaction->score($last->answer)->isFull()) {
            return 0;
        }

        return max(0, $this->triesAllowed - \count($item->tries));
    }

    /**
     * Ends the attempt for a reason; an attempt past its deadline ends at it, as run out of time.
     *
     * @throws AttemptRefused when it already ended
     */
    public function end(EndReason $reason, DateTimeImmutable $now, int $graceSeconds = 0): self
    {
        if ($this->isEnded()) {
            throw AttemptRefused::because(AttemptRefused::ENDED);
        }

        if ($this->deadline instanceof DateTimeImmutable && $this->isPastDeadline($now, $graceSeconds)) {
            return $this->ended($this->deadline, EndReason::TimeExpired);
        }

        return $this->ended($now, $reason);
    }

    /**
     * The attempt ended at its deadline when it passed, itself otherwise.
     */
    public function expireIfDue(DateTimeImmutable $now, int $graceSeconds = 0): self
    {
        if ($this->isEnded() || !$this->deadline instanceof DateTimeImmutable || !$this->isPastDeadline($now, $graceSeconds)) {
            return $this;
        }

        return $this->ended($this->deadline, EndReason::TimeExpired);
    }

    /**
     * Gives the answer to a question marked by hand its mark, from 0 to the question's points, once the attempt ended.
     *
     * @throws AttemptRefused when the attempt is open, the question is not marked by hand, or the mark is out of range
     */
    public function mark(int $position, Question $question, ManualMark $mark): self
    {
        $item = $this->item($position);

        if (!$this->isEnded()) {
            throw AttemptRefused::because(AttemptRefused::NOT_ENDED);
        }

        if ($question->id !== $item->question || $question->version !== $item->version || !$question->type()->isMarkedByHand()) {
            throw AttemptRefused::because(AttemptRefused::NOT_MANUAL);
        }

        if ($mark->mark->isNegative() || $mark->mark->isGreaterThan($item->points)) {
            throw AttemptRefused::because(AttemptRefused::MARK_OUT_OF_RANGE);
        }

        return $this->withItem($position, $item->withManual($mark));
    }

    /**
     * @throws AttemptRefused when no question is at the position
     */
    public function item(int $position): AttemptItem
    {
        return $this->items[$position] ?? throw AttemptRefused::because(AttemptRefused::UNKNOWN_ITEM);
    }

    private function openItem(int $position, Question $question, DateTimeImmutable $now, int $graceSeconds): AttemptItem
    {
        if ($this->isEnded()) {
            throw AttemptRefused::because(AttemptRefused::ENDED);
        }

        if ($this->isPastDeadline($now, $graceSeconds)) {
            throw AttemptRefused::because(AttemptRefused::EXPIRED);
        }

        $item = $this->item($position);

        if ($question->id !== $item->question || $question->version !== $item->version) {
            throw AttemptRefused::because(AttemptRefused::UNKNOWN_ITEM);
        }

        return $item;
    }

    private function withItem(int $position, AttemptItem $item): self
    {
        $items = array_map(static fn (AttemptItem $kept, int $at): AttemptItem => $at === $position ? $item : $kept, $this->items, array_keys($this->items));

        return new self($this->id, $this->assessment, $this->person, $this->startedAt, $this->deadline, $this->behaviour, $this->triesAllowed, $items, $this->passMark, $this->endedAt, $this->endReason);
    }

    private function ended(DateTimeImmutable $at, EndReason $reason): self
    {
        return new self($this->id, $this->assessment, $this->person, $this->startedAt, $this->deadline, $this->behaviour, $this->triesAllowed, $this->items, $this->passMark, $at, $reason);
    }
}
