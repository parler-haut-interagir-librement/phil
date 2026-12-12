<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * One thing the visitor gains, in a few words and a sentence.
 */
final readonly class Benefit
{
    public string $title;

    public ?string $text;

    /**
     * @throws InvalidLandingPage
     */
    public function __construct(string $title, ?string $text = null)
    {
        $this->title = Text::required($title, 'The title of a benefit');
        $this->text = Text::optional($text, 'The text of a benefit');
    }
}
