<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * Testimonials that back the page's promise.
 */
final readonly class Proof implements Section
{
    public ?string $title;

    /**
     * @param list<Testimonial> $testimonials
     *
     * @throws InvalidLandingPage when the list is empty
     */
    public function __construct(public array $testimonials, ?string $title = null)
    {
        if ([] === $testimonials) {
            throw InvalidLandingPage::because('A proof section holds at least one testimonial.');
        }

        $this->title = Text::optional($title, 'The title of a proof section');
    }

    public function kind(): SectionKind
    {
        return SectionKind::Proof;
    }

    public function texts(): array
    {
        $texts = null === $this->title ? [] : [$this->title];

        foreach ($this->testimonials as $testimonial) {
            array_push($texts, $testimonial->quote, $testimonial->author, ...(null === $testimonial->role ? [] : [$testimonial->role]));
        }

        return $texts;
    }

    public function itemCount(): int
    {
        return \count($this->testimonials);
    }
}
