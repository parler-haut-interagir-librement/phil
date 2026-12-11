<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application;

use Phil\WebmentionBundle\Application\Event\MentionShown;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Application\MentionEvents;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Application\MentionThread;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\RecordedEvents;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Mentions::class)]
#[CoversClass(MentionThread::class)]
final class MentionsTest extends TestCase
{
    private InMemoryMentionStore $store;

    private RecordedEvents $recorded;

    private Mentions $mentions;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
        $this->recorded = new RecordedEvents();
        $this->mentions = new Mentions($this->store, new MentionEvents($this->recorded));
    }

    private function reply(string $letter, ?string $parent, bool $approved = true, string $time = '2026-12-05 10:00:00'): Mention
    {
        $mention = Web::mention('https://source.example/'.$letter, id: str_repeat($letter, 32), time: $time)
            ->verified(MentionKind::Reply, null, '', null, $approved, Web::at(), null === $parent ? null : Web::url('https://source.example/'.$parent));
        $this->store->save($mention);

        return $mention;
    }

    /**
     * @param list<MentionThread> $threads
     *
     * @return list<mixed> each mention by the letter of its identifier, with its replies
     */
    private static function shape(array $threads): array
    {
        return array_map(static fn (MentionThread $thread): array => [$thread->mention->id[0] => self::shape($thread->replies)], $threads);
    }

    private function save(string $id, string $source, bool $approved, string $target = Web::TARGET): Mention
    {
        $mention = Web::mention($source, $target, $id)->verified(MentionKind::Mention, null, '', null, $approved, Web::at());
        $this->store->save($mention);

        return $mention;
    }

    public function testOnlyTheApprovedMentionsOfAPageAreShown(): void
    {
        $shown = $this->save(str_repeat('a', 32), 'https://source.example/1', true);
        $this->save(str_repeat('b', 32), 'https://source.example/2', false);
        $this->save(str_repeat('c', 32), 'https://source.example/3', true, 'https://example.com/other');

        self::assertSame([$shown], $this->mentions->shownFor(Web::url(Web::TARGET)));
        self::assertSame([$shown], $this->mentions->shownFor(Web::TARGET));
        self::assertSame([], $this->mentions->shownFor('not an address'));

        $local = $this->save(str_repeat('d', 32), 'https://source.example/4', true, 'http://localhost:8000/post');
        self::assertSame([$local], $this->mentions->shownFor('http://localhost:8000/post'));
    }

    public function testTheHeldMentionsWaitForAModerator(): void
    {
        $held = $this->save(str_repeat('b', 32), 'https://source.example/2', false);
        $this->save(str_repeat('a', 32), 'https://source.example/1', true);
        $this->save(str_repeat('c', 32), 'https://source.example/3', false);

        self::assertSame([$held], $this->mentions->held(1));
        self::assertCount(2, $this->mentions->held(10));
        self::assertSame($held, $this->mentions->find($held->id));
    }

    public function testAModeratorDecides(): void
    {
        $held = $this->save(str_repeat('b', 32), 'https://source.example/2', false);

        $approved = $this->mentions->decide($held->id, true);
        self::assertSame(MentionStatus::Approved, $approved?->status);
        self::assertEquals([new MentionShown($approved)], $this->recorded->events);
        self::assertSame(MentionStatus::Approved, $this->store->find($held->id)?->status);
        self::assertSame(MentionStatus::Refused, $this->mentions->decide($held->id, false)?->status);
        self::assertSame(MentionStatus::Refused, $this->store->find($held->id)?->status);
        self::assertEquals([new MentionShown($approved), new MentionWithdrawn($approved)], $this->recorded->events);
        self::assertNull($this->mentions->decide(str_repeat('f', 32), true));
        self::assertNull($this->store->find(str_repeat('f', 32)));
    }

    public function testAMentionIsForgotten(): void
    {
        $held = $this->save(str_repeat('b', 32), 'https://source.example/2', false);

        $this->mentions->forget($held->id);

        self::assertNull($this->mentions->find($held->id));
        self::assertSame([], $this->recorded->events);

        $shown = $this->save(str_repeat('a', 32), 'https://source.example/1', true);
        $this->mentions->forget($shown->id);
        $this->mentions->forget($shown->id);

        self::assertEquals([new MentionWithdrawn($shown)], $this->recorded->events);
    }

    public function testTheRepliesOfAPageAreThreaded(): void
    {
        $this->reply('a', null, time: '2026-12-05 10:01:00');
        $this->reply('b', 'a', time: '2026-12-05 10:02:00');
        $this->reply('c', 'b', time: '2026-12-05 10:03:00');
        $this->reply('d', 'a', time: '2026-12-05 10:04:00');
        $this->reply('e', null, time: '2026-12-05 10:05:00');

        self::assertSame([['a' => [['b' => [['c' => []]]], ['d' => []]]], ['e' => []]], self::shape($this->mentions->threadsFor(Web::TARGET)));
        self::assertSame($this->store->find(str_repeat('a', 32)), $this->mentions->threadsFor(Web::url(Web::TARGET))[0]->mention);
    }

    public function testAReplyArrivedBeforeItsParentJoinsItWhenItIsShown(): void
    {
        $this->reply('b', 'a', time: '2026-12-05 10:01:00');
        $this->reply('a', null, false, '2026-12-05 10:02:00');

        self::assertSame([['b' => []]], self::shape($this->mentions->threadsFor(Web::TARGET)));

        $this->mentions->decide(str_repeat('a', 32), true);

        self::assertSame([['a' => [['b' => []]]]], self::shape($this->mentions->threadsFor(Web::TARGET)));
    }

    public function testEachMentionAppearsOnceInACycle(): void
    {
        $this->reply('a', 'b', time: '2026-12-05 10:01:00');
        $this->reply('b', 'a', time: '2026-12-05 10:02:00');
        $this->reply('c', 'c', time: '2026-12-05 10:03:00');
        $this->store->save(Mention::fromArray(['reply_to' => 'https://source.example/d'] + Web::mention('https://source.example/d', id: str_repeat('d', 32), time: '2026-12-05 10:04:00')->decided(true)->toArray()));

        self::assertSame([['c' => []], ['d' => []], ['a' => [['b' => []]]]], self::shape($this->mentions->threadsFor(Web::TARGET)));
    }

    public function testNoThreadForAnAddressThatIsNotOne(): void
    {
        $this->reply('a', null);

        self::assertSame([], $this->mentions->threadsFor('not an address'));
        self::assertSame([], $this->mentions->threadsFor('https://example.com/other'));
    }
}
