<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure;

use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Domain\ValueObject\Author;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\TestCase;

/**
 * What every store of mentions does.
 */
abstract class MentionStoreContract extends TestCase
{
    abstract protected function store(): MentionStore;

    /**
     * @param list<Mention> $mentions
     *
     * @return list<string>
     */
    private function ids(array $mentions): array
    {
        return array_map(static fn (Mention $mention): string => $mention->id, $mentions);
    }

    public function testAMentionIsKeptAndReplaced(): void
    {
        $store = $this->store();
        $mention = Web::mention();

        self::assertNull($store->find(Web::ID));
        self::assertNull($store->findPair($mention->source, $mention->target));

        $store->save($mention);
        self::assertEquals($mention, $store->find(Web::ID));
        self::assertEquals($mention, $store->findPair(Web::url(Web::SOURCE), Web::url(Web::TARGET)));

        $verified = $mention->verified(MentionKind::Reply, Author::of('Ada', 'https://source.example/ada'), 'Hello', Web::at('2026-12-01 00:00:00'), true, Web::at('2026-12-05 11:00:00'));
        $store->save($verified);
        self::assertEquals($verified, $store->find(Web::ID));
        self::assertNull($store->find(str_repeat('f', 32)));
        self::assertNull($store->findPair(Web::url(Web::TARGET), Web::url(Web::SOURCE)));
        self::assertNull($store->findPair(Web::url(Web::SOURCE), Web::url('https://example.com/other')));
    }

    public function testAMentionIsAdmittedWhileTheQueueHasRoom(): void
    {
        $store = $this->store();
        $first = Web::mention('https://source.example/1', id: str_repeat('a', 32));
        $second = Web::mention('https://source.example/2', id: str_repeat('b', 32));

        self::assertTrue($store->admit($first, 2));
        self::assertTrue($store->admit($second, 2));
        self::assertFalse($store->admit(Web::mention('https://source.example/3', id: str_repeat('c', 32)), 2));

        self::assertEquals($first, $store->find(str_repeat('a', 32)));
        self::assertEquals($second, $store->find(str_repeat('b', 32)));
        self::assertNull($store->find(str_repeat('c', 32)));
        self::assertSame(2, $store->countDue());
    }

    public function testAMentionSentAgainIsAdmittedInItsOwnRowOnlyWhileTheQueueHasRoom(): void
    {
        $store = $this->store();
        $verified = Web::mention()->verified(MentionKind::Reply, null, 'Hello', null, false, Web::at('2026-12-05 11:00:00'));
        $store->save($verified);
        $store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32)));

        self::assertFalse($store->admit($verified->resent(), 1));
        self::assertFalse($store->find(Web::ID)?->due);

        self::assertTrue($store->admit($verified->resent(), 2));
        self::assertEquals($verified->resent(), $store->find(Web::ID));
        self::assertSame(2, $store->countDue());
        self::assertCount(2, $store->due(10));
    }

    public function testAnAdmissionKeepsWhatWasDecidedMeanwhile(): void
    {
        $store = $this->store();
        $found = Web::mention()->verified(MentionKind::Reply, Author::of('Ada', null), 'Hello', null, true, Web::at());
        $store->save($found->decided(false));

        self::assertTrue($store->admit($found->resent(), 1));
        self::assertEquals($found->decided(false)->resent(), $store->find(Web::ID));
        self::assertTrue($store->admit($found->resent(), 1), 'it is due already');
    }

    public function testAnAdmissionBringsBackNothingOfAMentionErasedMeanwhile(): void
    {
        $store = $this->store();

        self::assertTrue($store->admit(Web::mention()->verified(MentionKind::Reply, Author::of('Ada', null), 'Hello', null, true, Web::at())->resent(), 1));
        self::assertEquals(Web::mention(), $store->find(Web::ID));
    }

    public function testAMentionIsChangedAsTheStoreHoldsIt(): void
    {
        $store = $this->store();
        $store->save(Web::mention());
        $store->attempt(Web::ID, Web::at('2026-12-05 10:10:00'), Web::at());

        $changed = $store->change(Web::ID, static fn (Mention $kept): Mention => $kept->decided(true));

        self::assertEquals(Web::mention()->decided(true), $changed);
        self::assertEquals($changed, $store->find(Web::ID));
        self::assertEquals($changed, $store->change(Web::ID, static fn (Mention $kept): Mention => $kept));
        self::assertSame(2, $store->attempt(Web::ID, Web::at('2026-12-05 10:20:00'), Web::at('2026-12-05 10:15:00')));
    }

    public function testAChangeNeverAddsAMention(): void
    {
        $store = $this->store();

        self::assertNull($store->change(Web::ID, static fn (Mention $kept): Mention => $kept));
        self::assertNull($store->find(Web::ID));
    }

    public function testAMentionSavedAsItWasStaysOne(): void
    {
        $store = $this->store();
        $store->save(Web::mention());
        $store->save(Web::mention());

        self::assertCount(1, $store->due(10));
    }

    public function testEveryMentionAPageAtATime(): void
    {
        $store = $this->store();
        $ids = array_map(static fn (string $digit): string => str_repeat($digit, 32), ['c', 'a', 'b']);

        foreach ($ids as $id) {
            $store->save(Web::mention('https://source.example/'.$id, id: $id));
        }

        $read = static fn (array $mentions): array => array_map(static fn (Mention $mention): string => $mention->id, $mentions);
        self::assertSame([$ids[1], $ids[2]], $read($store->after(null, 2)));
        self::assertSame([$ids[0]], $read($store->after($ids[2], 2)));
        self::assertSame([], $store->after($ids[0], 2));
    }

    public function testTheMentionsDueTheOldestFirst(): void
    {
        $store = $this->store();
        $store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32), time: '2026-12-05 10:02:00'));
        $store->save(Web::mention('https://source.example/1', id: str_repeat('c', 32), time: '2026-12-05 10:01:00'));
        $store->save(Web::mention('https://source.example/0', id: str_repeat('a', 32), time: '2026-12-05 10:01:00'));
        $store->save(Web::mention('https://source.example/3', id: str_repeat('d', 32))->unreachable());

        self::assertSame([str_repeat('a', 32), str_repeat('c', 32), str_repeat('b', 32)], $this->ids($store->due(10)));
        self::assertSame([str_repeat('a', 32), str_repeat('c', 32)], $this->ids($store->due(2)));
        self::assertSame(3, $store->countDue());
    }

    public function testAnAttemptPutsAMentionBehindTheOthers(): void
    {
        $store = $this->store();
        [$first, $second, $third] = [str_repeat('a', 32), str_repeat('b', 32), str_repeat('c', 32)];
        $store->save(Web::mention('https://source.example/1', id: $first, time: '2026-12-05 10:01:00'));
        $store->save(Web::mention('https://source.example/2', id: $second, time: '2026-12-05 10:02:00'));
        $store->save(Web::mention('https://source.example/3', id: $third, time: '2026-12-05 10:05:00'));

        self::assertSame(1, $store->attempt($first, Web::at('2026-12-05 10:03:00'), Web::at('2026-12-05 10:00:00')));
        self::assertSame([$second, $first, $third], $this->ids($store->due(10)));
        self::assertSame([$second, $first], $this->ids($store->due(2)));

        self::assertSame(1, $store->attempt($second, Web::at('2026-12-05 10:05:00'), Web::at('2026-12-05 10:00:00')));
        self::assertSame([$first, $third, $second], $this->ids($store->due(10)));
        self::assertSame(3, $store->countDue());
    }

    public function testTheAttemptsAreCountedUntilTheMentionIsNoLongerDue(): void
    {
        $store = $this->store();
        $store->save(Web::mention());
        $store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32)));

        self::assertSame(1, $store->attempt(Web::ID, Web::at('2026-12-05 10:10:00'), Web::at('2026-12-05 10:05:00')));
        self::assertSame(0, $store->attempt(Web::ID, Web::at('2026-12-05 10:14:59'), Web::at('2026-12-05 10:09:59')));
        self::assertSame(2, $store->attempt(Web::ID, Web::at('2026-12-05 10:15:00'), Web::at('2026-12-05 10:10:00')));

        $store->save(Web::mention()->decided(false));
        self::assertSame(3, $store->attempt(Web::ID, Web::at('2026-12-05 10:25:00'), Web::at('2026-12-05 10:20:00')));
        self::assertSame(1, $store->attempt(str_repeat('b', 32), Web::at('2026-12-05 10:25:00'), Web::at('2026-12-05 10:20:00')));

        $store->save(Web::mention()->unreachable());
        self::assertSame(1, $store->attempt(Web::ID, Web::at('2026-12-05 10:26:00'), Web::at('2026-12-05 10:21:00')));
    }

    public function testTheAttemptOfAMentionTheStoreDoesNotHave(): void
    {
        $store = $this->store();

        self::assertSame(1, $store->attempt(Web::ID, Web::at(), Web::at()));
        self::assertSame(1, $store->attempt(Web::ID, Web::at(), Web::at()));

        $store->save(Web::mention());
        $store->attempt(Web::ID, Web::at('2026-12-05 10:10:00'), Web::at());
        $store->remove(Web::ID);
        $store->save(Web::mention());
        self::assertSame(1, $store->attempt(Web::ID, Web::at('2026-12-05 10:10:00'), Web::at()));
    }

    public function testTheMentionsOfATarget(): void
    {
        $store = $this->store();
        $store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32), time: '2026-12-05 10:02:00')->decided(true));
        $store->save(Web::mention('https://source.example/1', id: str_repeat('a', 32), time: '2026-12-05 10:01:00')->decided(true));
        $store->save(Web::mention('https://source.example/3', id: str_repeat('c', 32))->decided(false));
        $store->save(Web::mention('https://source.example/4', 'https://example.com/other', str_repeat('d', 32))->decided(true));

        self::assertSame([str_repeat('a', 32), str_repeat('b', 32)], $this->ids($store->forTarget(Web::url(Web::TARGET), [MentionStatus::Approved])));
        self::assertSame([str_repeat('c', 32), str_repeat('a', 32), str_repeat('b', 32)], $this->ids($store->forTarget(Web::url(Web::TARGET), [MentionStatus::Approved, MentionStatus::Refused])));
        self::assertSame([], $store->forTarget(Web::url(Web::TARGET), [MentionStatus::Held]));
        self::assertSame([], $store->forTarget(Web::url('https://example.com/none'), [MentionStatus::Approved]));
    }

    public function testTheMentionsOfAStatus(): void
    {
        $store = $this->store();
        $store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32), time: '2026-12-05 10:02:00')->decided(true));
        $store->save(Web::mention('https://source.example/1', 'https://example.com/other', str_repeat('a', 32), '2026-12-05 10:01:00')->decided(true));
        $store->save(Web::mention('https://source.example/3', id: str_repeat('c', 32))->decided(false));

        self::assertSame([str_repeat('a', 32), str_repeat('b', 32)], $this->ids($store->withStatus(MentionStatus::Approved, 10)));
        self::assertSame([str_repeat('a', 32)], $this->ids($store->withStatus(MentionStatus::Approved, 1)));
        self::assertSame([], $store->withStatus(MentionStatus::Gone, 10));
    }

    public function testAMentionIsRemoved(): void
    {
        $store = $this->store();
        $store->save(Web::mention());
        $store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32)));

        self::assertEquals(Web::mention(), $store->remove(Web::ID));
        self::assertNull($store->remove(Web::ID));

        self::assertNull($store->find(Web::ID));
        self::assertNull($store->findPair(Web::url(Web::SOURCE), Web::url(Web::TARGET)));
        self::assertNotNull($store->find(str_repeat('b', 32)));
        self::assertSame(1, $store->countDue());
    }

    public function testTheDiscardedMentionsPastTheMomentArePurged(): void
    {
        $store = $this->store();
        $old = '2026-11-01 10:00:00';
        $mention = static fn (string $letter, string $time = '2026-11-01 10:00:00'): Mention => Web::mention('https://source.example/'.$letter, id: str_repeat($letter, 32), time: $time);

        $store->save($mention('a')->unreachable());
        $store->save($mention('b')->unlinked(true, Web::at('2026-11-20 10:00:00')));
        $store->save($mention('c')->unreachable()->resent());
        $store->save($mention('d')->verified(MentionKind::Mention, null, '', null, false, Web::at($old)));
        $store->save($mention('e')->decided(false));
        $store->save($mention('f', '2026-11-10 00:00:00')->unreachable());
        $store->save($mention('9')->unlinked(true, Web::at('2026-11-05 10:00:00')));
        $store->save($mention('8', '2026-11-15 10:00:00')->unreachable());
        $store->save($mention('7')->unlinked(false, Web::at('2026-11-10 00:00:00')));

        self::assertSame(2, $store->purge(Web::at('2026-11-10 00:00:00')));
        self::assertNull($store->find(str_repeat('a', 32)));
        self::assertNull($store->find(str_repeat('9', 32)));

        foreach (['b', 'c', 'd', 'e', 'f', '8', '7'] as $kept) {
            self::assertNotNull($store->find(str_repeat($kept, 32)), $kept);
        }

        self::assertSame(0, $store->purge(Web::at('2026-11-10 00:00:00')));
        self::assertSame(4, $store->purge(Web::at('2026-12-01 00:00:00')));
        self::assertNotNull($store->find(str_repeat('c', 32)));
    }
}
