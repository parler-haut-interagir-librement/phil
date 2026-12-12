<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * Frequently asked questions, each answer folded under its question without JavaScript.
 */
final readonly class Faq implements Section
{
    public ?string $title;

    /**
     * @param list<Question> $questions
     *
     * @throws InvalidLandingPage when the list is empty
     */
    public function __construct(public array $questions, ?string $title = null)
    {
        if ([] === $questions) {
            throw InvalidLandingPage::because('A questions section holds at least one question.');
        }

        $this->title = Text::optional($title, 'The title of a questions section');
    }

    public function kind(): SectionKind
    {
        return SectionKind::Faq;
    }

    public function texts(): array
    {
        $texts = null === $this->title ? [] : [$this->title];

        foreach ($this->questions as $question) {
            $texts[] = $question->question;
            $texts[] = $question->answer;
        }

        return $texts;
    }

    public function itemCount(): int
    {
        return \count($this->questions);
    }
}
