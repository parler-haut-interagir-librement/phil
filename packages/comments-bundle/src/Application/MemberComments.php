<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Application;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\CommentsBundle\Domain\Exception\InvalidComment;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\Model\Thread;
use Phil\CommentsBundle\Domain\Repository\CommentRepository;
use Phil\CommentsBundle\Domain\Repository\ThreadRepository;
use Phil\CommentsBundle\Domain\ValueObject\FormerText;
use Phil\CommentsBundle\Domain\ValueObject\Member;
use Phil\Resource\ResourceReference;

/**
 * What a member wrote, for an access request, and its handing over to a stand-in when their account is erased.
 */
final readonly class MemberComments
{
    public const string STAND_IN = 'member:deleted-member';

    private ResourceReference $standIn;

    /**
     * @param string $standIn the reference the threads and comments of an erased account are given to
     *
     * @throws InvalidComment when it is named by an email address
     */
    public function __construct(
        private ThreadRepository $threads,
        private CommentRepository $comments,
        string $standIn = self::STAND_IN,
    ) {
        $this->standIn = ResourceReference::fromString(Member::reference(ResourceReference::fromString($standIn)));
    }

    /**
     * The threads the member opened and the comments they wrote, with the former texts of each. A former text says
     * whether the member wrote it, never who else did.
     *
     * @return array{threads: list<array<string, mixed>>, comments: list<array<string, mixed>>}
     */
    public function export(ResourceReference $member): array
    {
        return [
            'threads' => array_map(fn (Thread $thread): array => [
                'id' => $thread->id,
                'subject' => $thread->subject()->toString(),
                'suggestion' => $thread->suggestion()?->text,
                'created_at' => $this->time($thread->createdAt()),
            ], $this->threads->by($member)),
            'comments' => array_map(fn (array $written): array => $this->comment($member, ...$written), $this->comments->by($member)),
        ];
    }

    /**
     * Deletes the former texts of the member's comments, and gives their comments, their threads and what they edited
     * or resolved for others to the stand-in. Returns how many comments and threads changed hands; a second run finds
     * none.
     */
    public function forget(ResourceReference $member): int
    {
        return $this->comments->reassign($member, $this->standIn) + $this->threads->reassign($member, $this->standIn);
    }

    /**
     * @param list<FormerText> $formerTexts
     *
     * @return array<string, mixed>
     */
    private function comment(ResourceReference $member, Comment $comment, array $formerTexts): array
    {
        return [
            'id' => $comment->id,
            'thread' => $comment->thread,
            'body' => $comment->body(),
            'created_at' => $this->time($comment->createdAt()),
            'edited_at' => $this->time($comment->editedAt()),
            'former_texts' => array_map(fn (FormerText $former): array => [
                'body' => $former->body,
                'written_by_member' => $former->isBy($member),
                'written_at' => $this->time($former->writtenAt ?? $comment->createdAt()),
                'replaced_at' => $this->time($former->replacedAt),
            ], $formerTexts),
        ];
    }

    private function time(?DateTimeImmutable $moment): ?string
    {
        return $moment?->format(DateTimeInterface::ATOM);
    }
}
