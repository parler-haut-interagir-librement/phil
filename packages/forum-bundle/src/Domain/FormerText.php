<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain;

use DateTimeImmutable;
use Phil\DoctrineBehaviours\Version\RecordVersion;

/**
 * What a thread or a reply said before a revision: a reply has a text alone, an opening its title and its link too.
 */
final readonly class FormerText
{
    /**
     * @param ?string            $author     who wrote this text: the author of the post, or a moderator
     * @param ?DateTimeImmutable $writtenAt  when this text was revised into being; null for the text as first posted
     * @param DateTimeImmutable  $replacedAt when the next text took its place
     */
    public function __construct(
        public int $number,
        public ?string $author,
        public ?string $title,
        public ?string $link,
        public ?string $body,
        public ?DateTimeImmutable $writtenAt,
        public DateTimeImmutable $replacedAt,
    ) {
    }

    /**
     * The same text, said to be of another author.
     */
    public function by(string $author): self
    {
        return clone($this, ['author' => $author]);
    }

    public static function of(RecordVersion $version): self
    {
        $state = array_filter($version->state(), is_string(...));

        return new self(
            $version->number(),
            $version->createdBy(),
            $state['title'] ?? null,
            $state['link'] ?? null,
            $state['body'] ?? null,
            isset($state['editedAt']) ? new DateTimeImmutable($state['editedAt']) : null,
            $version->frozenAt(),
        );
    }
}
