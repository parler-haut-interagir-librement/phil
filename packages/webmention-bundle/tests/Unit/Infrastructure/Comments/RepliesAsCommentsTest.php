<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure\Comments;

use Override;
use Phil\CommentsBundle\Application\Comments;
use Phil\CommentsBundle\Application\DefaultCommentPolicy;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Infrastructure\Memory\InMemoryCommentRepository;
use Phil\CommentsBundle\Infrastructure\Memory\InMemoryThreadRepository;
use Phil\Resource\ResourceReference;
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Event\MentionShown;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\ValueObject\CommentLink;
use Phil\WebmentionBundle\Infrastructure\Comments\CommentSubjects;
use Phil\WebmentionBundle\Infrastructure\Comments\RepliesAsComments;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\RecordedLogs;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(RepliesAsComments::class)]
final class RepliesAsCommentsTest extends TestCase
{
    private InMemoryMentionStore $store;

    private InMemoryThreadRepository $threads;

    private InMemoryCommentRepository $comments;

    private RecordedLogs $logger;

    private int $ids = 0;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
        $this->threads = new InMemoryThreadRepository();
        $this->comments = new InMemoryCommentRepository();
        $this->logger = new RecordedLogs();
    }

    private function bridge(?ResourceReference $subject = null, bool $mayComment = true, ?ResourceReference $refused = null, bool $logged = true): RepliesAsComments
    {
        $policy = $mayComment && !$refused instanceof ResourceReference ? new DefaultCommentPolicy() : new RefusingPolicy($refused);
        $comments = new Comments($this->threads, $this->comments, new MockClock(Web::at()), $policy, fn (): string => 'id-'.++$this->ids);
        $subjects = new readonly class($subject ?? ResourceReference::of('page', '42')) implements CommentSubjects {
            public function __construct(
                private ResourceReference $subject,
            ) {
            }

            #[Override]
            public function subjectOf(Url $target): ?ResourceReference
            {
                return Web::TARGET === $target->toString() ? $this->subject : null;
            }
        };

        return new RepliesAsComments($this->store, $comments, $subjects, $logged ? $this->logger : null);
    }

    private function reply(string $letter, ?string $parent = null, string $content = 'Hello', string $target = Web::TARGET, MentionKind $kind = MentionKind::Reply): Mention
    {
        $mention = Web::mention('https://source.example/'.$letter, $target, str_repeat($letter, 32), '2026-12-05 10:0'.\ord($letter[0]) % 10 .':00')
            ->verified($kind, null, $content, null, true, Web::at(), null === $parent ? null : Web::url('https://source.example/'.$parent));
        $this->store->save($mention);

        return $mention;
    }

    private function show(RepliesAsComments $bridge, Mention $mention): ?CommentLink
    {
        $bridge->shown(new MentionShown($mention));

        return $this->store->find($mention->id)?->comment;
    }

    private function comment(?CommentLink $link): ?Comment
    {
        return $link instanceof CommentLink ? $this->comments->get($link->comment) : null;
    }

    public function testAShownReplyOpensAThreadOnThePage(): void
    {
        $link = $this->show($this->bridge(), $this->reply('a'));

        self::assertInstanceOf(CommentLink::class, $link);
        $thread = $this->threads->get($link->thread);
        self::assertNotNull($thread);
        self::assertTrue($thread->isOnPage());
        self::assertSame('page:42', $thread->subject()->toString());
        $comment = $this->comment($link);
        self::assertNotNull($comment);
        self::assertSame("Hello\n\nhttps://source.example/a", $comment->body());
        self::assertSame('webmention:'.str_repeat('a', 32), $comment->author()->toString());
        self::assertSame([], $this->logger->records);
    }

    public function testAReplyWithoutTextIsItsAddress(): void
    {
        self::assertSame('https://source.example/a', $this->comment($this->show($this->bridge(), $this->reply('a', content: '')))?->body());
    }

    public function testOnlyTheRepliesOfAPageWithAResourceBecomeComments(): void
    {
        $bridge = $this->bridge();

        self::assertNull($this->show($bridge, $this->reply('a', kind: MentionKind::Like)));
        self::assertNull($this->show($bridge, $this->reply('b', target: 'https://example.com/other')));
        self::assertSame(0, $this->ids);
    }

    public function testAReplyToACopiedReplyAnswersItInItsThread(): void
    {
        $bridge = $this->bridge();
        $parent = $this->show($bridge, $this->reply('a'));
        $child = $this->show($bridge, $this->reply('b', 'a'));

        self::assertSame($parent?->thread, $child?->thread);
        self::assertNotSame($parent?->comment, $child?->comment);
    }

    public function testRepliesArrivedBeforeTheirParentMoveIntoItsThread(): void
    {
        $bridge = $this->bridge();
        $this->store->save(Web::mention('https://source.example/a', id: str_repeat('a', 32), time: '2026-12-05 10:00:00'));
        $child = $this->show($bridge, $this->reply('b', 'a'));
        $grandchild = $this->show($bridge, $this->reply('c', 'b'));
        $other = $this->show($bridge, $this->reply('d'));

        self::assertSame($child?->thread, $grandchild?->thread);

        $parent = $this->show($bridge, $this->reply('a'));

        self::assertNotNull($parent);
        $moved = $this->store->find(str_repeat('b', 32))?->comment;
        $movedGrandchild = $this->store->find(str_repeat('c', 32))?->comment;
        self::assertSame($parent->thread, $moved?->thread);
        self::assertSame($parent->thread, $movedGrandchild?->thread);
        self::assertNull($this->threads->get((string) $child?->thread));
        $this->assertInstanceOf(CommentLink::class, $child);
        self::assertNull($this->comment($child));
        $this->assertInstanceOf(CommentLink::class, $grandchild);
        self::assertNull($this->comment($grandchild));
        self::assertNotSame($parent->thread, $this->store->find(str_repeat('d', 32))?->comment?->thread);
        self::assertSame($other, $this->store->find(str_repeat('d', 32))?->comment);

        $bodies = array_map(static fn (Comment $comment): string => $comment->body(), $this->comments->ofThreads([$parent->thread]));
        self::assertSame(["Hello\n\nhttps://source.example/a", "Hello\n\nhttps://source.example/b", "Hello\n\nhttps://source.example/c"], $bodies);
    }

    public function testACommentDeletedByAModeratorIsWrittenAgainWhenItMoves(): void
    {
        $bridge = $this->bridge();
        $child = $this->show($bridge, $this->reply('b', 'a'));
        $this->assertInstanceOf(CommentLink::class, $child);
        $comment = $this->comment($child);
        self::assertNotNull($comment);
        $this->comments->remove($comment);

        $parent = $this->show($bridge, $this->reply('a'));

        self::assertSame($parent?->thread, $this->store->find(str_repeat('b', 32))?->comment?->thread);
    }

    public function testAReplyWhoseParentsThreadIsDeletedOpensItsOwn(): void
    {
        $bridge = $this->bridge();
        $parent = $this->show($bridge, $this->reply('a'));
        $thread = $this->threads->get((string) $parent?->thread);
        self::assertNotNull($thread);
        $this->threads->remove($thread);

        $child = $this->show($bridge, $this->reply('b', 'a'));

        self::assertNotNull($child);
        self::assertNotSame($parent?->thread, $child->thread);
        self::assertTrue($this->threads->get($child->thread)?->isOnPage());
    }

    public function testARefusedReplyStaysAMention(): void
    {
        self::assertNull($this->show($this->bridge(mayComment: false), $this->reply('a')));
        self::assertSame([['warning', 'A Webmention reply could not become a comment: it stays a mention.', ['mention' => str_repeat('a', 32), 'reason' => 'The policy does not allow to comment on this resource.']]], $this->logger->records);
    }

    public function testARefusalWithoutLoggerIsSilent(): void
    {
        self::assertNull($this->show($this->bridge(mayComment: false, logged: false), $this->reply('a')));
        self::assertSame([], $this->logger->records);
    }

    public function testARefusedParentLeavesItsRepliesWhereTheyAre(): void
    {
        $bridge = $this->bridge(refused: ResourceReference::of('webmention', str_repeat('a', 32)));
        $child = $this->show($bridge, $this->reply('b', 'a'));

        self::assertNull($this->show($bridge, $this->reply('a')));
        self::assertSame($child, $this->store->find(str_repeat('b', 32))?->comment);
        $this->assertInstanceOf(CommentLink::class, $child);
        self::assertNotNull($this->comment($child));
    }

    public function testAWithdrawnReplyLosesItsComment(): void
    {
        $bridge = $this->bridge();
        $link = $this->show($bridge, $this->reply('a'));
        $linked = $this->store->find(str_repeat('a', 32));
        self::assertNotNull($linked);

        $this->store->save($linked->decided(false));
        $bridge->withdrawn(new MentionWithdrawn($linked));
        $this->assertInstanceOf(CommentLink::class, $link);

        self::assertNull($this->comment($link));
        self::assertNull($this->threads->get($link->thread));
        self::assertNull($this->store->find(str_repeat('a', 32))?->comment);

        $bridge->withdrawn(new MentionWithdrawn($linked));
        self::assertNull($this->store->find(str_repeat('a', 32))?->comment);
    }

    public function testAnErasedReplyLosesItsCommentAndStaysErased(): void
    {
        $bridge = $this->bridge();
        $this->show($bridge, $this->reply('a'));
        $linked = $this->store->find(str_repeat('a', 32));
        self::assertNotNull($linked);
        $this->store->remove($linked->id);

        $bridge->withdrawn(new MentionWithdrawn($linked));

        self::assertNull($this->store->find($linked->id));
        self::assertNull($this->comment($linked->comment));
    }

    public function testAWithdrawnMentionWithoutCommentChangesNothing(): void
    {
        $mention = $this->reply('a');

        $this->bridge()->withdrawn(new MentionWithdrawn($mention));

        self::assertSame($mention, $this->store->find($mention->id));
        self::assertSame(0, $this->ids);
    }

    public function testTheAuthorOfAComment(): void
    {
        self::assertSame('webmention:'.Web::ID, RepliesAsComments::author(Web::mention())->toString());
    }
}
