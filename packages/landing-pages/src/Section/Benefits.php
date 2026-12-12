<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * What the visitor gains, as a list.
 */
final readonly class Benefits implements Section
{
    public ?string $title;

    /**
     * @param list<Benefit> $benefits
     *
     * @throws InvalidLandingPage when the list is empty
     */
    public function __construct(public array $benefits, ?string $title = null)
    {
        if ([] === $benefits) {
            throw InvalidLandingPage::because('A benefits section holds at least one benefit.');
        }

        $this->title = Text::optional($title, 'The title of a benefits section');
    }

    public function kind(): SectionKind
    {
        return SectionKind::Benefits;
    }

    public function texts(): array
    {
        $texts = null === $this->title ? [] : [$this->title];

        foreach ($this->benefits as $benefit) {
            array_push($texts, $benefit->title, ...(null === $benefit->text ? [] : [$benefit->text]));
        }

        return $texts;
    }

    public function itemCount(): int
    {
        return \count($this->benefits);
    }
}
