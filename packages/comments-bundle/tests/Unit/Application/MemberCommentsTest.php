<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Tests\Unit\Application;

use Phil\CommentsBundle\Application\Comments;
use Phil\CommentsBundle\Application\MemberComments;
use Phil\CommentsBundle\Domain\Exception\InvalidComment;
use Phil\CommentsBundle\Domain\ValueObject\Anchor;
use Phil\CommentsBundle\Infrastructure\Memory\InMemoryCommentRepository;
use Phil\CommentsBundle\Infrastructure\Memory\InMemoryThreadRepository;
use Phil\CommentsBundle\Infrastructure\Privacy\CommentsPrivacy;
use Phil\CommentsBundle\Tests\Unit\Fixture\Policy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What a member wrote, given to them and handed over when their account is erased.
 */
#[CoversClass(MemberComments::class)]
#[CoversClass(CommentsPrivacy::class)]
final class MemberCommentsTest extends TestCase
{
    public function testAnAccessRequestGivesTheFormerTextsAndAnErasureDeletesThem(): void
    {
        $threads = new InMemoryThreadRepository();
        $store = new InMemoryCommentRepository();
        $clock = new MockClock('2026-11-06 10:00:00 UTC');
        $next = 0;
        $comments = new Comments($threads, $store, $clock, new Policy(), static function () use (&$next): string {
            return 'id'.++$next;
        });
        $bob = ResourceReference::of('user', 'bob');
        $comments->open(ResourceReference::of('page', '1'), Anchor::of(null, null, 0, 'cat'), $bob, 'One', 'dog');
        $clock->sleep(3600);
        $comments->edit('id2', ResourceReference::of('user', 'ada'), 'Two');
        $comments->edit('id2', $bob, 'Three');

        $members = new MemberComments($threads, $store);
        $privacy = new CommentsPrivacy($members);
        $subject = DataSubject::fromString('user:bob');

        self::assertSame('comments', $privacy->module()->value);
        self::assertSame([
            'threads' => [['id' => 'id1', 'subject' => 'page:1', 'suggestion' => 'dog', 'created_at' => '2026-11-06T10:00:00+00:00']],
            'comments' => [[
                'id' => 'id2',
                'thread' => 'id1',
                'body' => 'Three',
                'created_at' => '2026-11-06T10:00:00+00:00',
                'edited_at' => '2026-11-06T11:00:00+00:00',
                'former_texts' => [
                    ['body' => 'Two', 'written_by_member' => false, 'written_at' => '2026-11-06T11:00:00+00:00', 'replaced_at' => '2026-11-06T11:00:00+00:00'],
                    ['body' => 'One', 'written_by_member' => true, 'written_at' => '2026-11-06T10:00:00+00:00', 'replaced_at' => '2026-11-06T11:00:00+00:00'],
                ],
            ]],
        ], $privacy->export($subject));
        self::assertSame([], $privacy->export(DataSubject::fromString('user:cy')));
        self::assertSame([], $privacy->export(DataSubject::fromString('bob@example.org')));

        $report = $privacy->erase($subject);
        self::assertSame([
            'phil_comment.author' => ErasureEffect::Pseudonymised,
            'phil_comment_thread.author' => ErasureEffect::Pseudonymised,
            'phil_record_version' => ErasureEffect::Deleted,
        ], $report->effects);
        self::assertSame([], $comments->history('id2', ResourceReference::of('user', 'ada')));
        self::assertSame(['member:deleted-member', 'member:deleted-member'], [$store->get('id2')?->author()->toString(), $threads->get('id1')?->author()->toString()]);
        self::assertSame([], $privacy->export($subject));
        self::assertEquals([$report, $report], [$privacy->erase($subject), $privacy->erase(DataSubject::fromString('bob@example.org'))]);
    }

    public function testTheCommentsAndTheThreadsHandedOverAreCounted(): void
    {
        $threads = new InMemoryThreadRepository();
        $store = new InMemoryCommentRepository();
        $comments = new Comments($threads, $store, new MockClock(), new Policy());
        $bob = ResourceReference::of('user', 'bob');
        $thread = $comments->openOnPage(ResourceReference::of('page', '1'), $bob, 'One')->thread;
        $comments->reply($thread->id, $bob, 'Two');
        $members = new MemberComments($threads, $store, 'user:gone');

        $export = $members->export($bob);
        self::assertNull($export['threads'][0]['suggestion'] ?? null);
        self::assertNull($export['comments'][0]['edited_at'] ?? null);
        self::assertCount(2, $export['comments']);
        self::assertSame([3, 0], [$members->forget($bob), $members->forget($bob)]);
        self::assertSame('user:gone', $thread->author()->toString());
    }

    public function testTheStandInIsNoEmailAddress(): void
    {
        $this->expectException(InvalidComment::class);
        new MemberComments(new InMemoryThreadRepository(), new InMemoryCommentRepository(), 'user:ghost@example.org');
    }
}
