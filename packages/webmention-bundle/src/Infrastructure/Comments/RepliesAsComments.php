<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Comments;

use LogicException;
use Phil\CommentsBundle\Application\Comments;
use Phil\CommentsBundle\Application\Discussion;
use Phil\CommentsBundle\Application\Exception\NotFound;
use Phil\CommentsBundle\Domain\Exception\CommentsException;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\Resource\ResourceReference;
use Phil\WebmentionBundle\Application\Event\MentionShown;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Domain\ValueObject\CommentLink;
use Psr\Log\LoggerInterface;

/**
 * Copies each shown reply into phil/comments-bundle, on the resource CommentSubjects gives its page, as the comment of
 * the author `webmention:<mention id>`: its excerpt, then the address of its source. Likes, reposts, bookmarks and plain
 * mentions stay mentions.
 *
 * A reply whose parent is a shown reply already copied answers it in the same thread; otherwise it opens a thread on
 * the page. When a parent arrives after its replies, the comments of the threads they opened move into its thread:
 * each reply appears once, under the reply it answers. A withdrawn reply — refused, gone, erased — has its comment
 * deleted.
 *
 * The application's CommentPolicy must let the `webmention` authors comment on these resources; a refusal is logged
 * and the reply stays a mention. The comment of a withdrawn reply is deleted through `$withdrawals`, whose policy allows
 * it: a page that no longer takes comments must not keep it.
 */
final readonly class RepliesAsComments
{
    public const string AUTHOR_KIND = 'webmention';

    public function __construct(
        private MentionStore $store,
        private Comments $comments,
        private CommentSubjects $subjects,
        private ?LoggerInterface $logger = null,
        private ?Comments $withdrawals = null,
    ) {
    }

    public static function author(Mention $mention): ResourceReference
    {
        return ResourceReference::of(self::AUTHOR_KIND, $mention->id);
    }

    public function shown(MentionShown $event): void
    {
        $mention = $event->mention;

        if (MentionKind::Reply !== $mention->kind) {
            return;
        }

        $subject = $this->subjects->subjectOf($mention->target);

        if (!$subject instanceof ResourceReference) {
            return;
        }

        $siblings = $this->store->forTarget($mention->target, [MentionStatus::Approved]);
        $linked = $this->write($mention, $subject, $this->parentThread($mention, $siblings));

        if (!$linked instanceof CommentLink) {
            return;
        }

        foreach ($siblings as $child) {
            if ($child->answers($mention) && $child->comment instanceof CommentLink && $child->comment->thread !== $linked->thread) {
                $this->move($child->comment->thread, $linked->thread, $siblings, $subject);
            }
        }
    }

    public function withdrawn(MentionWithdrawn $event): void
    {
        $link = $event->mention->comment;

        if (!$link instanceof CommentLink) {
            return;
        }

        try {
            $this->delete($event->mention, $link);
        } catch (CommentsException $commentsException) {
            $this->logger?->warning('The comment of a withdrawn Webmention reply could not be deleted.', ['mention' => $event->mention->id, 'comment' => $link->comment, 'thread' => $link->thread, 'reason' => $commentsException->getMessage()]);

            return;
        }

        // The reply may have been shown again since, with another comment.
        $this->store->change($event->mention->id, static fn (Mention $kept): Mention => $kept->comment?->comment === $link->comment ? $kept->linkedTo(null) : $kept);
    }

    /**
     * @throws CommentsException when the policy refuses it
     */
    private function delete(Mention $mention, CommentLink $link): void
    {
        try {
            ($this->withdrawals ?? $this->comments)->delete($link->comment, self::author($mention));
        } catch (NotFound) {
            // Deleted already, by a moderator of the comments: nothing left to remove.
        }
    }

    /**
     * @param list<Mention> $siblings
     */
    private function parentThread(Mention $mention, array $siblings): ?string
    {
        foreach ($siblings as $parent) {
            if ($mention->answers($parent) && $parent->comment instanceof CommentLink) {
                return $parent->comment->thread;
            }
        }

        return null;
    }

    /**
     * Moves every reply copied into a thread to another, the oldest first, so that they follow their new parent.
     *
     * @param list<Mention> $siblings
     */
    private function move(string $from, string $to, array $siblings, ResourceReference $subject): void
    {
        foreach ($siblings as $reply) {
            if ($reply->comment?->thread !== $from) {
                continue;
            }

            try {
                $this->comments->delete($reply->comment->comment, self::author($reply));
            } catch (NotFound) {
                // Deleted already: written again in its new thread all the same.
            } catch (CommentsException $commentsException) {
                // Written again, it would appear twice.
                $this->logger?->warning('A Webmention reply could not follow its parent: its comment stays where it is.', ['mention' => $reply->id, 'comment' => $reply->comment->comment, 'reason' => $commentsException->getMessage()]);

                continue;
            }

            $this->write($reply, $subject, $to);
        }
    }

    /**
     * Writes the reply as a comment, in the thread when one is given and still exists, on the page otherwise.
     */
    private function write(Mention $mention, ResourceReference $subject, ?string $thread): ?CommentLink
    {
        $author = self::author($mention);
        $body = '' === $mention->content ? $mention->source->toString() : $mention->content."\n\n".$mention->source->toString();

        try {
            $discussion = $this->discussion($subject, $thread, $author, $body);
        } catch (CommentsException $commentsException) {
            $this->logger?->warning('A Webmention reply could not become a comment: it stays a mention.', ['mention' => $mention->id, 'reason' => $commentsException->getMessage()]);

            return null;
        }

        $written = array_last(array_filter($discussion->comments, static fn (Comment $comment): bool => $comment->isBy($author)))
            ?? throw new LogicException('phil/comments-bundle answered without the comment it wrote.');
        $link = CommentLink::of($discussion->thread->id, $written->id);
        $kept = $this->store->change($mention->id, static fn (Mention $kept): Mention => $kept->status->isShown() ? $kept->linkedTo($link) : $kept);

        if ($kept?->comment?->comment !== $link->comment) {
            // Refused or erased while the comment was written.
            $this->delete($mention, $link);

            return null;
        }

        return $link;
    }

    private function discussion(ResourceReference $subject, ?string $thread, ResourceReference $author, string $body): Discussion
    {
        if (null !== $thread) {
            try {
                return $this->comments->reply($thread, $author, $body);
            } catch (NotFound) {
                // The parent's thread was deleted: the reply opens its own.
            }
        }

        return $this->comments->openOnPage($subject, $author, $body);
    }
}
