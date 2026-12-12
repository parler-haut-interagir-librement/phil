<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * The opening of a page: the headline, a lead, the main action and a picture.
 */
final readonly class Hero implements Section
{
    public string $headline;

    public ?string $lead;

    /**
     * @throws InvalidLandingPage
     */
    public function __construct(string $headline, ?string $lead = null, public ?Action $action = null, public ?Image $image = null)
    {
        $this->headline = Text::required($headline, 'The headline of a hero');
        $this->lead = Text::optional($lead, 'The lead of a hero');
    }

    public function kind(): SectionKind
    {
        return SectionKind::Hero;
    }

    public function texts(): array
    {
        return array_values(array_filter([$this->headline, $this->lead, $this->action?->label, $this->image?->alt], static fn (?string $text): bool => null !== $text));
    }

    public function itemCount(): int
    {
        return 0;
    }
}
