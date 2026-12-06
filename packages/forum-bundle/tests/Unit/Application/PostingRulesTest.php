<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ForumBundle\Application\PostingRules;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\PostingRefused;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Infrastructure\Memory\InMemoryForumRepository;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\Blocks;
use Phil\ForumBundle\Tests\Unit\Fixture\DetachedRepository;
use Phil\ForumBundle\Tests\Unit\Fixture\Newcomers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PostingRules::class)]
final class PostingRulesTest extends TestCase
{
    use AssertsThrown;

    private const string THREAD = '01JKT00000000000000000000A';

    private InMemoryForumRepository $repository;

    private DateTimeImmutable $now;

    private int $passed = 0;

    protected function setUp(): void
    {
        $this->repository = new InMemoryForumRepository();
        $this->now = new DateTimeImmutable('2026-12-02 10:00:00 UTC');
    }

    public function testTheLimitsAreBounded(): void
    {
        self::assertInstanceOf(PostingRules::class, $this->rules(0, 0));
        self::assertInstanceOf(PostingRules::class, $this->rules(1000, 1000));
        self::assertThrown(InvalidForum::class, 'A new account posts 0 to 1000 threads or replies a day.', fn (): PostingRules => $this->rules(-1, 0));
        self::assertThrown(InvalidForum::class, 'A new account posts 0 to 1000 threads or replies a day.', fn (): PostingRules => $this->rules(0, -1));
        self::assertThrown(InvalidForum::class, 'A new account posts 0 to 1000 threads or replies a day.', fn (): PostingRules => $this->rules(1001, 0));
        self::assertThrown(InvalidForum::class, 'A new account posts 0 to 1000 threads or replies a day.', fn (): PostingRules => $this->rules(0, 1001));
    }

    public function testTheDefaultsAreThreeThreadsTwentyRepliesAndNoLinks(): void
    {
        $rules = new PostingRules($this->repository, new Newcomers(), new Blocks());
        [$forum, $thread] = $this->forumAndThread();

        for ($i = 0; $i < 3; ++$i) {
            $rules->checkThread('newbie', null, 'Text.', $this->now);
            $this->repository->save($this->thread(\sprintf('01JKT0000000000000000001%02d', $i), 'newbie'));
        }

        self::assertThrown(PostingRefused::class, 'A new account starts at most 3 threads a day.', fn () => $rules->checkThread('newbie', null, 'Text.', $this->now));

        for ($i = 0; $i < 20; ++$i) {
            $rules->checkReply($forum, $thread, 'newbie', 'Text.', null, $this->now);
            $this->repository->savePost(new Post(\sprintf('01JKT0000000000000000002%02d', $i), self::THREAD, 'newbie', 'Text.', null, $this->now));
        }

        self::assertThrown(PostingRefused::class, 'A new account posts at most 20 replies a day.', fn () => $rules->checkReply($forum, $thread, 'newbie', 'Text.', null, $this->now));
        self::assertThrown(PostingRefused::class, 'A new account posts no links yet.', static fn () => $rules->checkLinks('newbie', null, 'See http://example.org'));
    }

    public function testTheDayIsTheLastTwentyFourHours(): void
    {
        $rules = $this->rules(1, 1);
        [$forum, $thread] = $this->forumAndThread();
        $this->repository->save($this->thread('01JKT00000000000000000001A', 'newbie', $this->now->modify('-1 day')));
        $this->repository->savePost(new Post('01JKT00000000000000000002A', self::THREAD, 'newbie', 'Text.', null, $this->now->modify('-1 day')));

        self::assertThrown(PostingRefused::class, 'at most 1 threads a day', fn () => $rules->checkThread('newbie', null, 'Text.', $this->now));
        self::assertThrown(PostingRefused::class, 'at most 1 replies a day', fn () => $rules->checkReply($forum, $thread, 'newbie', 'Text.', null, $this->now));

        $later = $this->now->modify('+1 second');
        $this->pass(static fn () => $rules->checkThread('newbie', null, 'Text.', $later));
        $this->pass(static fn () => $rules->checkReply($forum, $thread, 'newbie', 'Text.', null, $later));
        self::assertSame(2, $this->passed);
    }

    public function testLinksWhenAllowedAndForOldHands(): void
    {
        [$forum, $thread] = $this->forumAndThread();
        $open = $this->rules(3, 20, true);
        $this->pass(fn () => $open->checkThread('newbie', 'https://example.org', 'See HTTPS://example.org', $this->now));
        $this->pass(fn () => $open->checkReply($forum, $thread, 'newbie', 'See www.example.org', null, $this->now));
        $this->pass(static fn () => $open->checkLinks('newbie', 'https://example.org', null));

        $closed = $this->rules(0, 0);
        $this->pass(fn () => $closed->checkThread('ana', 'https://example.org', null, $this->now));
        $this->pass(fn () => $closed->checkReply($forum, $thread, 'ana', 'See www.example.org', null, $this->now));
        $this->pass(static fn () => $closed->checkLinks('ana', 'https://example.org', null));
        $this->pass(static fn () => $closed->checkLinks('newbie', null, 'No address, only awww.'));
        self::assertSame(7, $this->passed);

        self::assertThrown(PostingRefused::class, 'no links yet', fn () => $closed->checkThread('newbie', 'https://example.org', null, $this->now));
        self::assertThrown(PostingRefused::class, 'no links yet', static fn () => $closed->checkLinks('newbie', 'https://example.org', null));
        self::assertThrown(PostingRefused::class, 'no links yet', fn () => $closed->checkReply($forum, $thread, 'newbie', 'Go to WWW.example.org', null, $this->now));
    }

    public function testABlockAndTheSlowMode(): void
    {
        $rules = $this->rules(3, 20);
        [$forum, $thread] = $this->forumAndThread();

        self::assertThrown(ActionNotAllowed::class, 'does not take replies from you', fn () => $rules->checkReply($forum, $thread, 'ana', 'Text.', 'grumpy', $this->now));
        $this->pass(fn () => $rules->checkReply($forum, $thread, 'grumpy', 'Text.', 'grumpy', $this->now));

        $forum->slowDown(60);
        $this->repository->savePost(new Post('01JKT00000000000000000002A', self::THREAD, 'ana', 'Text.', null, $this->now->modify('-20 seconds')));

        try {
            $rules->checkReply($forum, $thread, 'ana', 'Text.', null, $this->now);
            self::fail('No wait was asked.');
        } catch (PostingRefused $postingRefused) {
            self::assertSame(40, $postingRefused->retryAfter);
            self::assertSame('The thread takes one reply every 60 seconds from each member.', $postingRefused->getMessage());
        }

        $this->pass(fn () => $rules->checkReply($forum, $thread, 'ana', 'Text.', null, $this->now->modify('+40 seconds')));
        $this->pass(fn () => $rules->checkReply($forum, $thread, 'bob', 'Text.', null, $this->now));

        $thread->slowDown(0);
        $this->pass(fn () => $rules->checkReply($forum, $thread, 'ana', 'Text.', null, $this->now));
        self::assertSame(4, $this->passed);
    }

    public function testNoSlowModeAsksNothingOfTheStore(): void
    {
        $store = new DetachedRepository($this->repository);
        $rules = new PostingRules($store, new Newcomers(), new Blocks());
        [$forum, $thread] = $this->forumAndThread();

        $rules->checkReply($forum, $thread, 'ana', 'Text.', null, $this->now);
        $withoutSlowMode = $store->argumentsOf('lastReplyBy');

        $forum->slowDown(60);
        $rules->checkReply($forum, $thread, 'ana', 'Text.', null, $this->now);
        $withSlowMode = $store->argumentsOf('lastReplyBy');

        self::assertSame([], $withoutSlowMode);
        self::assertCount(1, $withSlowMode);
    }

    /**
     * Runs a check expected to pass, and counts it.
     */
    private function pass(callable $check): void
    {
        $check();
        ++$this->passed;
    }

    private function rules(int $threads, int $replies, bool $links = false): PostingRules
    {
        return new PostingRules($this->repository, new Newcomers(), new Blocks(), $threads, $replies, $links);
    }

    /**
     * @return array{Forum, Thread}
     */
    private function forumAndThread(): array
    {
        $forum = new Forum('general', 'General');
        $this->repository->saveForum($forum);
        $thread = $this->thread(self::THREAD, 'ana');
        $this->repository->save($thread);

        return [$forum, $thread];
    }

    private function thread(string $id, string $author, ?DateTimeImmutable $at = null): Thread
    {
        return new Thread($id, 'general', $author, 'A thread', null, 'Text.', [], $at ?? $this->now);
    }
}
