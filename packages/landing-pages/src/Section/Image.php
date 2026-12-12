<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Href;
use Phil\LandingPages\Text;

/**
 * The picture of a hero. Its text alternative is required, and empty only for a picture that says nothing more than the
 * headline; its size, when known, keeps the page from jumping as it loads.
 */
final readonly class Image
{
    public string $src;

    public string $alt;

    /**
     * @param string   $alt    what the picture shows; "" for a decorative picture
     * @param int|null $width  in pixels
     * @param int|null $height in pixels
     *
     * @throws InvalidLandingPage
     */
    public function __construct(string $src, string $alt, public ?int $width = null, public ?int $height = null)
    {
        $this->src = Href::image($src, 'The address of an image');
        $this->alt = Text::optional($alt, 'The text alternative of an image') ?? '';

        if ((null !== $width && $width < 1) || (null !== $height && $height < 1)) {
            throw InvalidLandingPage::because('The size of an image is at least 1 pixel.');
        }
    }
}
