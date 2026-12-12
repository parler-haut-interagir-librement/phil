<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Href;
use Phil\LandingPages\Text;

/**
 * The link a visitor follows: a label and an address that cannot run code.
 */
final readonly class Action
{
    public string $label;

    public string $href;

    /**
     * @throws InvalidLandingPage
     */
    public function __construct(string $label, string $href)
    {
        $this->label = Text::required($label, 'The label of an action');
        $this->href = Href::link($href, 'The address of an action');
    }
}
