<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * A question visitors ask, and its answer.
 */
final readonly class Question
{
    public string $question;

    public string $answer;

    /**
     * @param string $answer paragraphs split by a blank line
     *
     * @throws InvalidLandingPage
     */
    public function __construct(string $question, string $answer)
    {
        $this->question = Text::required($question, 'A question');
        $this->answer = Text::required($answer, 'The answer to a question');
    }
}
