<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\Resource\ResourceReference;

/**
 * What a comment said before an edit.
 */
final readonly class FormerText
{
    /**
     * @param ?ResourceReference $author     who wrote this text: the author of the comment, or whoever moderated it
     * @param ?DateTimeImmutable $writtenAt  when this text was edited into being; null for the text as first written
     * @param DateTimeImmutable  $replacedAt when the next text took its place
     */
    public function __construct(
        public int $number,
        public ?ResourceReference $author,
        public string $body,
        public ?DateTimeImmutable $writtenAt,
        public DateTimeImmutable $replacedAt,
    ) {
    }

    public function isBy(ResourceReference $member): bool
    {
        return $this->author instanceof ResourceReference && $this->author->equals($member);
    }

    /**
     * The same text, said to be of another author.
     */
    public function by(ResourceReference $author): self
    {
        return clone($this, ['author' => $author]);
    }

    public static function of(RecordVersion $version): self
    {
        $state = array_filter($version->state(), is_string(...));
        $author = $version->createdBy();

        return new self(
            $version->number(),
            null === $author ? null : ResourceReference::fromString($author),
            $state['body'] ?? '',
            isset($state['editedAt']) ? new DateTimeImmutable($state['editedAt']) : null,
            $version->frozenAt(),
        );
    }
}
