<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application\Linking;

/**
 * A title of another page found in the text of a page, not linked yet: the block it is in, the slug and title of the
 * page, and the text as written there.
 */
final readonly class LinkProposal
{
    public function __construct(
        public string $blockId,
        public string $slug,
        public string $title,
        public string $text,
    ) {
    }
}
