<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * The action again, further down the page, with a title and a note such as a deadline or a price.
 */
final readonly class CallToAction implements Section
{
    public ?string $title;

    public ?string $note;

    /**
     * @throws InvalidLandingPage
     */
    public function __construct(public Action $action, ?string $title = null, ?string $note = null)
    {
        $this->title = Text::optional($title, 'The title of a call to action');
        $this->note = Text::optional($note, 'The note of a call to action');
    }

    public function kind(): SectionKind
    {
        return SectionKind::CallToAction;
    }

    public function texts(): array
    {
        return array_values(array_filter([$this->title, $this->note, $this->action->label], static fn (?string $text): bool => null !== $text));
    }

    public function itemCount(): int
    {
        return 0;
    }
}
