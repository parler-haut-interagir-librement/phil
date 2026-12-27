<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\AttemptItem;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Definition\Certainty;
use Phil\Assessment\Exception\AttemptRefused;
use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Question\Question;
use Phil\AssessmentBundle\Application\Exception\AssessmentRefused;
use Phil\AssessmentBundle\Domain\Model\StoredAttempt;
use Phil\AssessmentBundle\Domain\Repository\AssessmentRepository;
use Phil\AssessmentBundle\Domain\Repository\AttemptRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The attempts of people at the assessments: started or resumed within the attempts allowed, their answers recorded
 * as the behaviour says, ended, and closed at their deadline when read after it. The clock is the server's; a write is
 * made over the revision read, a new attempt under its number among the person's, and done again from a fresh read when
 * another request came first.
 */
final readonly class Attempts
{
    private const int WRITES = 3;

    public function __construct(
        private AttemptRepository $attempts,
        private AssessmentRepository $assessments,
        private QuestionRepository $questions,
        private ClockInterface $clock,
        private int $graceSeconds,
    ) {
    }

    /**
     * The person's open attempt at the assessment, or a new one when they have attempts left. Of two requests that
     * start one at once, one adds it and the other resumes it: the person never gets more attempts than allowed.
     *
     * @throws AssessmentRefused when the person used every attempt allowed, or other requests kept starting one first
     * @throws UnknownQuestion   when the bank lacks a question of the assessment
     */
    public function start(Assessment $assessment, string $person): Attempt
    {
        for ($write = 1; $write <= self::WRITES; ++$write) {
            $now = $this->clock->now();
            $taken = $this->attempts->of($assessment->id, $person);

            foreach ($taken as $attempt) {
                if (!$attempt->isEnded() && !$attempt->isPastDeadline($now, $this->graceSeconds)) {
                    return $attempt;
                }
            }

            if (null !== $assessment->maxAttempts && \count($taken) >= $assessment->maxAttempts) {
                throw new AssessmentRefused(AssessmentRefused::NO_ATTEMPTS_LEFT);
            }

            $attempt = Attempt::start(Uuid::v7()->toRfc4122(), $assessment, $this->questions, $person, $this->assessments->accommodation($assessment->id, $person), $now);

            // The number is unique with the assessment and the person: a request that started one at the same time
            // took it, and the attempts are read again, the other request's to resume or the limit to refuse.
            if ($this->attempts->add($attempt, \count($taken) + 1)) {
                return $attempt;
            }
        }

        throw new AssessmentRefused(AssessmentRefused::BUSY);
    }

    /**
     * The attempts the person may still make, null without a limit.
     */
    public function attemptsLeft(Assessment $assessment, string $person): ?int
    {
        return null === $assessment->maxAttempts ? null : max(0, $assessment->maxAttempts - \count($this->attempts->of($assessment->id, $person)));
    }

    /**
     * @return list<Attempt> the person's attempts at the assessment, each closed at its deadline when it passed
     */
    public function of(Assessment $assessment, string $person): array
    {
        $now = $this->clock->now();

        return array_map(fn (Attempt $attempt): Attempt => $attempt->expireIfDue($now, $this->graceSeconds), $this->attempts->of($assessment->id, $person));
    }

    /**
     * The attempt, closed and kept so at its deadline when it passed.
     */
    public function find(string $id): ?Attempt
    {
        $stored = $this->attempts->find($id);

        if (!$stored instanceof StoredAttempt) {
            return null;
        }

        $expired = $stored->attempt->expireIfDue($this->clock->now(), $this->graceSeconds);

        if ($expired !== $stored->attempt) {
            $this->attempts->update($expired, $stored->revision);
        }

        return $expired;
    }

    /**
     * Records the answers sent: every one in deferred mode, the one checked in interactive mode, or every one that
     * changed when the attempt is sent; then ends it when it is sent. An answer sent empty takes away the one recorded
     * in deferred mode, and leaves the tries made in interactive mode; an answer not sent changes nothing; an answer
     * refused is said by its position, the others are kept.
     *
     * @param array<array-key, mixed> $answers     the answers by position; one not sent is absent or null
     * @param array<array-key, mixed> $certainties the certainty of each answer by position, 1 to 3
     *
     * @throws AssessmentRefused when other requests kept changing the attempt
     */
    public function answer(string $id, array $answers, array $certainties, ?int $check, bool $submit): AnswerOutcome
    {
        for ($write = 1; $write <= self::WRITES; ++$write) {
            $stored = $this->attempts->find($id) ?? throw new AssessmentRefused(AssessmentRefused::BUSY);
            [$attempt, $refused] = $this->apply($stored, $answers, $certainties, $check, $submit);

            if ($attempt === $stored->attempt || $this->attempts->update($attempt, $stored->revision)) {
                return new AnswerOutcome($attempt, $refused);
            }
        }

        throw new AssessmentRefused(AssessmentRefused::BUSY);
    }

    /**
     * The question at a position of an attempt, in the version it showed.
     *
     * @throws UnknownQuestion when the bank lost that version
     */
    public function question(Attempt $attempt, int $position): Question
    {
        $item = $attempt->item($position);

        return $this->questions->find($item->question, $item->version) ?? throw UnknownQuestion::named($item->question, $item->version);
    }

    /**
     * @param array<array-key, mixed> $answers
     * @param array<array-key, mixed> $certainties
     *
     * @return array{Attempt, array<int, string>}
     */
    private function apply(StoredAttempt $stored, array $answers, array $certainties, ?int $check, bool $submit): array
    {
        $now = $this->clock->now();
        $attempt = $stored->attempt->expireIfDue($now, $this->graceSeconds);
        $refused = [];

        if ($attempt->isEnded()) {
            return [$attempt, $attempt === $stored->attempt ? [-1 => AttemptRefused::ENDED] : [-1 => AttemptRefused::EXPIRED]];
        }

        foreach ($attempt->items as $position => $item) {
            $input = $answers[$position] ?? null;

            if (null === $input || (null !== $check && $check !== $position) || (null === $check && !$submit && $attempt->behaviour->isInteractive())) {
                continue;
            }

            if ($this->isEmpty($input)) {
                $attempt = $this->withoutAnswer($attempt, $position);

                continue;
            }

            try {
                $question = $this->question($attempt, $position);
                $answer = $question->interaction instanceof ChoiceInteraction ? $question->interaction->answerShown($input, $attempt->seedFor($question->id)) : $question->interaction->answer($input);

                if ($submit && $attempt->behaviour->isInteractive() && (0 === $attempt->triesLeft($position, $question) || true === $item->lastTry()?->answer->equals($answer))) {
                    continue;
                }

                $attempt = $attempt->record($position, $question, $answer, $now, $this->certainty($certainties[$position] ?? null), $this->graceSeconds);
            } catch (InvalidAnswer $invalidAnswer) {
                $refused[$position] = $invalidAnswer->reason;
            } catch (AttemptRefused $attemptRefused) {
                $refused[$position] = $attemptRefused->reason;
            }
        }

        if ($submit) {
            $attempt = $attempt->end(EndReason::Submitted, $now, $this->graceSeconds);
        }

        return [$attempt, $refused];
    }

    /**
     * The attempt without the answer recorded at a position; a try made in interactive mode is not taken back.
     */
    private function withoutAnswer(Attempt $attempt, int $position): Attempt
    {
        $item = $attempt->item($position);

        if ($attempt->behaviour->isInteractive() || [] === $item->tries) {
            return $attempt;
        }

        $unanswered = new AttemptItem($item->question, $item->version, $item->points, $item->stimulus, $item->stimulusVersion);
        $items = array_map(static fn (AttemptItem $kept): AttemptItem => $kept === $item ? $unanswered : $kept, $attempt->items);

        return new Attempt($attempt->id, $attempt->assessment, $attempt->person, $attempt->startedAt, $attempt->deadline, $attempt->behaviour, $attempt->triesAllowed, $items, $attempt->passMark);
    }

    private function certainty(mixed $value): ?Certainty
    {
        return \is_string($value) && 1 === preg_match('/^[1-3]$/D', $value) ? Certainty::from((int) $value) : null;
    }

    private function isEmpty(mixed $input): bool
    {
        if (\is_string($input)) {
            return '' === trim($input);
        }

        if (\is_array($input)) {
            return [] === array_filter($input, static fn (mixed $value): bool => !\is_string($value) || '' !== trim($value));
        }

        return false;
    }
}
