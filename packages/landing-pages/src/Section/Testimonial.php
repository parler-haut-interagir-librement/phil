<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * What someone said, signed: a page shows no unsigned praise.
 */
final readonly class Testimonial
{
    public string $quote;

    public string $author;

    public ?string $role;

    /**
     * @param string|null $role what makes the author worth hearing, such as "Organizer, Festival X"
     *
     * @throws InvalidLandingPage
     */
    public function __construct(string $quote, string $author, ?string $role = null)
    {
        $this->quote = Text::required($quote, 'The quote of a testimonial');
        $this->author = Text::required($author, 'The author of a testimonial');
        $this->role = Text::optional($role, 'The role of a testimonial author');
    }
}
