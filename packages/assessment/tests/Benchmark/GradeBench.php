<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Definition\AssessmentItem;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Format\AssessmentDocument;
use Phil\Assessment\Format\AttemptFormat;
use Phil\Assessment\Grading\AttemptResult;
use Phil\Assessment\Grading\Grader;
use Phil\Assessment\Grading\ItemStatistics;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Tests\Fixtures\Samples;

/**
 * The hot paths of an assessment of 500 questions: marking an attempt, reading it back from its storage, reading the
 * bank's document, and the statistics of 200 marked attempts.
 */
final readonly class GradeBench
{
    private InMemoryQuestionRepository $bank;

    private Attempt $attempt;

    /** @var array<string, mixed> */
    private array $stored;

    private string $document;

    /** @var list<AttemptResult> */
    private array $results;

    public function __construct()
    {
        $this->bank = new InMemoryQuestionRepository();
        $questions = [];
        $items = [];

        foreach (range(1, 500) as $index) {
            $sample = Samples::all()[$index % 8];
            $question = new Question('q'.$index, 1, $sample->stem, $sample->interaction);
            $this->bank->add($question);
            $questions[] = $question;
            $items[] = new AssessmentItem($question->id, Decimal::fromInt(1));
        }

        $this->bank->addStimulus(Samples::stimulus());
        $now = new DateTimeImmutable('2026-11-24 10:00:00 UTC');
        $attempt = Attempt::start('bench', new Assessment('bench', 'Bench', $items, Behaviour::interactive(3, Decimal::of('0.25'))), $this->bank, 'ada', null, $now);

        foreach ($questions as $position => $question) {
            $attempt = $attempt->record($position, $question, $question->interaction->answer($this->answer($question)), $now);
        }

        $this->attempt = $attempt;
        $this->stored = AttemptFormat::toArray($attempt);
        $this->document = new AssessmentDocument([Samples::stimulus()], $questions)->toJson();
        $grader = new Grader($this->bank);
        $result = $grader->grade($attempt);
        $this->results = array_map(static fn (int $index): AttemptResult => new AttemptResult('a'.$index, $result->items, Decimal::fromInt($index), $result->maximum, false, null, null), range(1, 200));
    }

    public function benchGrade(): void
    {
        new Grader($this->bank)->grade($this->attempt);
    }

    public function benchReadStoredAttempt(): void
    {
        AttemptFormat::fromArray($this->stored);
    }

    public function benchReadDocument(): void
    {
        AssessmentDocument::fromJson($this->document);
    }

    public function benchStatistics(): void
    {
        ItemStatistics::of($this->results);
    }

    private function answer(Question $question): mixed
    {
        return match ($question->type()->value) {
            'single_choice' => 'paris',
            'multiple_choice' => ['a', 'b'],
            'true_false' => 'true',
            'short_answer' => 'V. Hugo',
            'numeric' => '3.14',
            'matching' => ['fr' => 'paris'],
            'ordering' => ['venus', 'mercury', 'earth', 'mars'],
            'cloze' => ['colour' => 'blue'],
            default => 'An essay.',
        };
    }
}
