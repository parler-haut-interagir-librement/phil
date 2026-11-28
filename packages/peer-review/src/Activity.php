<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use DateTimeInterface;
use Phil\PeerReview\Calibration\CalibrationPolicy;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Internal\Identifier;
use Phil\ProposalReview\Criterion;
use Phil\ProposalReview\Exception\InvalidInput as InvalidScores;
use Phil\ProposalReview\Score;
use Phil\ProposalReview\Scoring;

/**
 * A peer assessment activity: its dated phases, the rubric every assessment fills — peers, authors on their own work,
 * teachers and calibration examples alike —, and its policy. The application keeps it where it likes and passes it to
 * each call; the library stores only what the participants do.
 */
final readonly class Activity
{
    public const int MAX_CRITERIA = 50;

    public string $id;

    /** @var non-empty-list<Criterion> */
    public array $rubric;

    /**
     * @param list<Criterion> $rubric the criteria, each on its own scale and with its weight
     *
     * @throws InvalidInput
     */
    public function __construct(
        string $id,
        public Schedule $schedule,
        array $rubric,
        public ActivityPolicy $policy = new ActivityPolicy(),
    ) {
        $this->id = Identifier::check($id, 'activity');

        if ([] === $rubric || \count($rubric) > self::MAX_CRITERIA) {
            throw InvalidInput::because(\sprintf('A rubric has 1 to %d criteria.', self::MAX_CRITERIA));
        }

        $ids = array_map(static fn (Criterion $criterion): string => $criterion->id, $rubric);

        if (\count(array_unique($ids)) !== \count($ids)) {
            throw InvalidInput::because('The criteria of a rubric have distinct identifiers.');
        }

        $this->rubric = $rubric;

        $calibration = $policy->calibration;

        if ($calibration instanceof CalibrationPolicy && !$schedule->has(Phase::Calibration)) {
            throw InvalidInput::because('An activity that calibrates its reviewers dates a calibration phase.');
        }

        if (!$calibration instanceof CalibrationPolicy && $schedule->has(Phase::Calibration)) {
            throw InvalidInput::because('An activity that dates a calibration phase has its calibration examples.');
        }

        foreach ($calibration->examples ?? [] as $example) {
            $this->check($example->reference, \sprintf('example "%s"', $example->id));
        }
    }

    public function phaseAt(DateTimeInterface $instant): Phase
    {
        return $this->schedule->phaseAt($instant);
    }

    /**
     * Checks that the scores fill the rubric: every criterion once, within its scale, and nothing else.
     *
     * @param list<Score> $scores
     *
     * @throws InvalidInput
     */
    public function check(array $scores, string $what = 'the assessment'): void
    {
        try {
            Scoring::check($this->rubric, $scores);
        } catch (InvalidScores $invalidScores) {
            throw InvalidInput::because(\sprintf('The scores of %s do not fill the rubric: %s', $what, $invalidScores->getMessage()));
        }
    }

    /**
     * The score of a filled rubric, from 0 to 1.
     *
     * @param list<Score> $scores
     */
    public function score(array $scores): float
    {
        return Scoring::review($this->rubric, $scores);
    }
}
