<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain\ValueObject;

use Phil\WebmentionBundle\Domain\Exception\InvalidStoredMention;

/**
 * The comment a shown reply became in phil/comments-bundle, and the thread that holds it: enough to delete it when the
 * mention is withdrawn, and to answer it in the same thread when a reply to this reply arrives.
 */
final readonly class CommentLink
{
    /** The longest identifier comments-bundle gives a thread or a comment. */
    public const int MAX_ID = 36;

    private function __construct(
        public string $thread,
        public string $comment,
    ) {
    }

    /**
     * @throws InvalidStoredMention when an identifier is empty or longer than MAX_ID
     */
    public static function of(string $thread, string $comment): self
    {
        foreach ([$thread, $comment] as $id) {
            if ('' === $id || \strlen($id) > self::MAX_ID) {
                throw InvalidStoredMention::because(\sprintf('a comment is linked by identifiers of 1 to %d characters.', self::MAX_ID));
            }
        }

        return new self($thread, $comment);
    }

    /**
     * @return array{thread: string, comment: string}
     */
    public function toArray(): array
    {
        return ['thread' => $this->thread, 'comment' => $this->comment];
    }
}
