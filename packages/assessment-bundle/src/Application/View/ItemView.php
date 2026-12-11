<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application\View;

use Phil\Assessment\Score\Step;

/**
 * A question as a screen shows it: its stem and options, the stimulus above it when it is the first of its stimulus,
 * the answer recorded, the tries, and — once the answer is final — the feedback and the expected answers. Before that,
 * nothing it holds tells the expected answers.
 */
final readonly class ItemView
{
    /**
     * @param array<string, mixed>                                                   $presentation
     * @param array{title: string, text: string}|null                                $stimulus
     * @param string|list<string>|array<string, string>|null                         $answer
     * @param array{full: bool, share: string, steps: list<Step>, text: string}|null $feedback
     * @param array<string, mixed>|null                                              $solution
     */
    public function __construct(
        public int $position,
        public string $question,
        public int $version,
        public string $type,
        public string $stem,
        public string $points,
        public array $presentation,
        public ?array $stimulus,
        public string|array|null $answer,
        public ?int $certainty,
        public bool $asksCertainty,
        public int $triesUsed,
        public int $triesLeft,
        public bool $final,
        public ?array $feedback,
        public ?array $solution,
        public ?string $refused,
    ) {
    }

    /**
     * The value recorded for a key of a map answer, or the empty text.
     */
    public function answerFor(string $key): string
    {
        return \is_array($this->answer) ? $this->answer[$key] ?? '' : '';
    }

    /**
     * Whether a list answer holds the identifier, or a text answer is it.
     */
    public function chose(string $id): bool
    {
        return \is_array($this->answer) ? \in_array($id, $this->answer, true) : $id === $this->answer;
    }
}
