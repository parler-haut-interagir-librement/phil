<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Source;

use DateTimeImmutable;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\ValueObject\Author;

/**
 * What the h-entry of a source page says of its mention: its kind, its author, an excerpt, its date, and the page it
 * answers when that is another than the target.
 */
final readonly class EntryFacts
{
    public function __construct(
        public MentionKind $kind = MentionKind::Mention,
        public ?Author $author = null,
        public string $content = '',
        public ?DateTimeImmutable $published = null,
        public ?Url $replyTo = null,
    ) {
    }
}
