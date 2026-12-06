<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\ValueObject;

/**
 * One `[[Target#anchor|label]]` found in a text: the title it points to, the slug of that title, the anchor and the
 * label when written, and where the link sits in the text, in bytes.
 */
final readonly class WikiLink
{
    public function __construct(
        public string $title,
        public string $slug,
        public ?string $anchor,
        public ?string $label,
        public int $offset,
        public int $length,
    ) {
    }

    /** The text shown for the link: its label, or else its title. */
    public function text(): string
    {
        return $this->label ?? $this->title;
    }
}
