<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use Phil\ForumBundle\Application\ForumPages;
use Phil\ForumBundle\Application\ThreadPage;
use Phil\ForumBundle\Domain\Enum\PostSort;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ForumPages::class)]
#[CoversClass(ThreadPage::class)]
final class ForumPagesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testTheListingsPinFirstThenSort(): void
    {
        $old = $this->world->thread('ana', 'general', 'Old');
        $voted = $this->world->thread('ana', 'general', 'Voted');
        $pinned = $this->world->thread('ana', 'general', 'Pinned');
        $this->world->thread('ana', 'general', 'New');
        $this->world->votes->vote($voted->id(), 'bob');
        $this->world->votes->vote($voted->id(), 'cy');
        $this->world->replies->reply($old->id(), 'bob', 'Bump.');
        $this->world->threads->pin($pinned->id(), 'mod');

        self::assertSame(['Pinned', 'Old', 'New', 'Voted'], $this->titles($this->world->pages->threads('general')));
        self::assertSame(['Pinned', 'New', 'Voted', 'Old'], $this->titles($this->world->pages->threads('general', ThreadSort::New)));
        self::assertSame(['Pinned', 'Voted', 'New', 'Old'], $this->titles($this->world->pages->threads('general', ThreadSort::Top)));
        self::assertSame('Voted', $this->titles($this->world->pages->threads('general', ThreadSort::Hot))[1]);
        self::assertSame(['Old', 'New'], $this->titles($this->world->pages->threads('general', ThreadSort::Latest, null, 2, 1)));
    }

    public function testHiddenAndArchivedThreadsAndThePolicy(): void
    {
        $hidden = $this->world->thread('ana', 'general', 'Hidden');
        $archived = $this->world->thread('ana', 'general', 'Archived');
        $this->world->thread('ana', 'general', 'Shown');
        $this->world->threads->show($hidden->id(), 'mod', Visibility::Hidden);
        $this->world->threads->archive($archived->id(), 'mod');

        self::assertSame(['Shown'], $this->titles($this->world->pages->threads('general')));
        self::assertSame(['Shown'], $this->titles($this->world->pages->threads('general', ThreadSort::Latest, 'bob')));
        self::assertSame(['Shown', 'Hidden'], $this->titles($this->world->pages->threads('general', ThreadSort::Latest, 'mod')));
        self::assertSame(['Shown', 'Archived'], $this->titles($this->world->pages->threads('general', ThreadSort::Latest, 'bob', withArchived: true)));
        self::assertThrown(ActionNotAllowed::class, 'You are banned.', fn (): array => $this->world->pages->threads('general', ThreadSort::Latest, 'banned'));
        self::assertThrown(ActionNotAllowed::class, 'Staff only.', fn (): array => $this->world->pages->threads('staff', ThreadSort::Latest, 'bob'));
        self::assertThrown(InvalidForum::class, 'A listing returns 1 to 200 rows', fn (): array => $this->world->pages->threads('general', limit: 201));
        self::assertThrown(InvalidForum::class, 'A listing returns 1 to 200 rows', fn (): ThreadPage => $this->world->pages->page($hidden->id(), offset: -1));
    }

    public function testAPageInEachOrder(): void
    {
        $thread = $this->world->thread();
        $first = $this->world->replies->reply($thread->id(), 'bob', 'First.');
        $this->world->clock->modify('+1 minute');
        $second = $this->world->replies->reply($thread->id(), 'cy', 'Second.');
        $this->world->clock->modify('+1 minute');
        $third = $this->world->replies->reply($thread->id(), 'dee', 'Third.');
        $this->world->votes->vote($second->id(), 'ana');
        $this->world->votes->vote($second->id(), 'bob');
        $this->world->votes->vote($third->id(), 'ana');

        self::assertSame([$first->id(), $second->id(), $third->id()], $this->ids($this->world->pages->page($thread->id())->posts));
        self::assertSame([$third->id(), $second->id(), $first->id()], $this->ids($this->world->pages->page($thread->id(), null, PostSort::Newest)->posts));
        self::assertSame([$second->id(), $third->id(), $first->id()], $this->ids($this->world->pages->page($thread->id(), null, PostSort::Votes)->posts));
        self::assertSame([$third->id()], $this->ids($this->world->pages->page($thread->id(), null, PostSort::Votes, 1, 1)->posts));
        self::assertSame([$second->id()], $this->ids($this->world->pages->page($thread->id(), null, PostSort::Oldest, 1, 1)->posts));

        $page = $this->world->pages->page($thread->id(), 'ana');
        self::assertFalse($page->redirected);
        self::assertSame(PostSort::Oldest, $page->sort);
        self::assertSame([$thread->id(), $first->id(), $second->id(), $third->id()], $page->subjectIds());
        self::assertSame([$second->id(), $third->id()], $this->world->pages->votedBy('ana', $page));
    }

    public function testAHiddenThreadIsFoundByItsModeratorsOnly(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'Hidden reply.');
        $this->world->replies->show($reply->id(), 'mod', Visibility::Hidden);

        self::assertSame([], $this->world->pages->page($thread->id(), 'bob')->posts);
        self::assertSame([$reply->id()], $this->ids($this->world->pages->page($thread->id(), 'mod')->posts));
        self::assertSame([$reply->id()], $this->ids($this->world->pages->page($thread->id(), 'mod', PostSort::Votes)->posts));

        $this->world->threads->show($thread->id(), 'mod', Visibility::Hidden);
        self::assertThrown(ThreadNotFound::class, 'No thread', fn (): ThreadPage => $this->world->pages->page($thread->id()));
        self::assertThrown(ThreadNotFound::class, 'No thread', fn (): ThreadPage => $this->world->pages->page($thread->id(), 'bob'));
        self::assertSame($thread->id(), $this->world->pages->page($thread->id(), 'mod')->thread->id());
    }

    public function testALongChainOfMergesIsNotFollowedForever(): void
    {
        $threads = [];

        for ($i = 0; $i < 10; ++$i) {
            $threads[] = $this->world->thread();
        }

        for ($i = 1; $i < 9; ++$i) {
            $threads[$i - 1]->mergeInto($threads[$i]->id());
            $this->world->store->save($threads[$i - 1]);
        }

        self::assertSame($threads[8]->id(), $this->world->pages->page($threads[0]->id())->thread->id());
        $threads[8]->mergeInto($threads[9]->id());
        $this->world->store->save($threads[8]);
        self::assertThrown(ThreadNotFound::class, 'No thread "'.$threads[0]->id().'"', fn (): ThreadPage => $this->world->pages->page($threads[0]->id()));
        self::assertSame($threads[9]->id(), $this->world->pages->page($threads[1]->id())->thread->id());
    }

    public function testTheDefaultPagesHoldThirtyThreadsAndFiftyReplies(): void
    {
        $thread = $this->world->thread();
        $this->world->store->forget();

        $this->world->pages->threads('general');
        $this->world->pages->page($thread->id());

        self::assertSame([30, 0], \array_slice($this->world->store->argumentsOf('list')[0], 4));
        self::assertSame([50, 0], \array_slice($this->world->store->argumentsOf('postsIn')[0], 2, 2));
    }

    public function testAPageTellsWhenItFollowedAMerge(): void
    {
        $into = $this->world->thread();
        $from = $this->world->thread();
        $this->world->splits->merge($from->id(), $into->id(), 'mod');

        self::assertTrue($this->world->pages->page($from->id())->redirected);
        self::assertFalse($this->world->pages->page($into->id())->redirected);
    }

    public function testLocatingAReply(): void
    {
        $thread = $this->world->thread();
        $reply = $this->world->replies->reply($thread->id(), 'bob', 'Here.');

        self::assertSame($thread->id(), $this->world->pages->locate($reply->id()));
        self::assertNull($this->world->pages->locate('01JKQ00000000000000000000Z'));
    }

    /**
     * @param list<Thread> $threads
     *
     * @return list<string>
     */
    private function titles(array $threads): array
    {
        return array_map(static fn (Thread $thread): string => $thread->title(), $threads);
    }

    /**
     * @param list<Post> $posts
     *
     * @return list<string>
     */
    private function ids(array $posts): array
    {
        return array_map(static fn (Post $post): string => $post->id(), $posts);
    }
}
