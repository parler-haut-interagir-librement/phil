<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application;

use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Mentions::class)]
final class MentionsTest extends TestCase
{
    private InMemoryMentionStore $store;

    private Mentions $mentions;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
        $this->mentions = new Mentions($this->store);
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

        self::assertSame(MentionStatus::Approved, $this->mentions->decide($held->id, true)?->status);
        self::assertSame(MentionStatus::Approved, $this->store->find($held->id)?->status);
        self::assertSame(MentionStatus::Refused, $this->mentions->decide($held->id, false)?->status);
        self::assertSame(MentionStatus::Refused, $this->store->find($held->id)?->status);
        self::assertNull($this->mentions->decide(str_repeat('f', 32), true));
        self::assertNull($this->store->find(str_repeat('f', 32)));
    }

    public function testAMentionIsForgotten(): void
    {
        $held = $this->save(str_repeat('b', 32), 'https://source.example/2', false);

        $this->mentions->forget($held->id);

        self::assertNull($this->mentions->find($held->id));
    }
}
