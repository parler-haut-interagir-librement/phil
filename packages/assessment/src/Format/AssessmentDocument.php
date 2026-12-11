<?php

declare(strict_types=1);

namespace Phil\Assessment\Format;

use JsonException;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\Stimulus;

/**
 * The exchange format `phil-assessment/1`: stimuli, questions and assessments in one JSON document, written and read
 * back the same. Reading is bounded — 4 MiB, a depth of 32, 5,000 questions or stimuli, 200 assessments — and every
 * field is checked before anything is built.
 */
final readonly class AssessmentDocument
{
    public const string FORMAT = 'phil-assessment/1';

    public const int MAX_BYTES = 4 * 1024 * 1024;

    public const int MAX_DEPTH = 32;

    public const int MAX_QUESTIONS = 5000;

    public const int MAX_ASSESSMENTS = 200;

    /**
     * @param list<Stimulus>   $stimuli
     * @param list<Question>   $questions
     * @param list<Assessment> $assessments
     */
    public function __construct(
        public array $stimuli = [],
        public array $questions = [],
        public array $assessments = [],
    ) {
    }

    /**
     * @throws InvalidDocument when the text is not a document of this format within its bounds
     */
    public static function fromJson(string $json): self
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidDocument::because(\sprintf('A document is %d bytes at most.', self::MAX_BYTES));
        }

        try {
            $data = json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidDocument::because('The document is not JSON within a depth of '.self::MAX_DEPTH.'.', $jsonException);
        }

        $fields = Fields::of($data, 'document');

        if (self::FORMAT !== $fields->string('format')) {
            throw InvalidDocument::at('document.format', 'is not '.self::FORMAT);
        }

        $stimuli = $fields->list('stimuli', true);
        $questions = $fields->list('questions', true);
        $assessments = $fields->list('assessments', true);

        if (\count($stimuli) > self::MAX_QUESTIONS || \count($questions) > self::MAX_QUESTIONS || \count($assessments) > self::MAX_ASSESSMENTS) {
            throw InvalidDocument::because(\sprintf('A document holds %d stimuli, %d questions and %d assessments at most.', self::MAX_QUESTIONS, self::MAX_QUESTIONS, self::MAX_ASSESSMENTS));
        }

        return new self(
            array_map(static fn (mixed $item, int $index): Stimulus => QuestionFormat::stimulusFromArray($item, 'document.stimuli['.$index.']'), $stimuli, array_keys($stimuli)),
            array_map(static fn (mixed $item, int $index): Question => QuestionFormat::fromArray($item, 'document.questions['.$index.']'), $questions, array_keys($questions)),
            array_map(static fn (mixed $item, int $index): Assessment => AssessmentFormat::fromArray($item, 'document.assessments['.$index.']'), $assessments, array_keys($assessments)),
        );
    }

    public function toJson(): string
    {
        return json_encode([
            'format' => self::FORMAT,
            'stimuli' => array_map(QuestionFormat::stimulusToArray(...), $this->stimuli),
            'questions' => array_map(QuestionFormat::toArray(...), $this->questions),
            'assessments' => array_map(AssessmentFormat::toArray(...), $this->assessments),
        ], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION)."\n";
    }
}
