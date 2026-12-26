<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\ValueObject;

use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;

/**
 * A page where listeners support the podcast, and the words of its link: the `podcast:funding` of the feed.
 */
final readonly class Funding
{
    public const int MAX_LABEL = 128;

    public string $url;

    public string $label;

    /**
     * @throws InputRefused
     */
    public function __construct(string $url, string $label)
    {
        $this->url = Text::address($url);
        $this->label = Text::line($label, self::MAX_LABEL);
    }
}
