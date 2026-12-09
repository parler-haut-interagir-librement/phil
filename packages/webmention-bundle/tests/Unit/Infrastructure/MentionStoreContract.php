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

        $store->remove(Web::ID);

        self::assertNull($store->find(Web::ID));
        self::assertNull($store->findPair(Web::url(Web::SOURCE), Web::url(Web::TARGET)));
        self::assertNotNull($store->find(str_repeat('b', 32)));
        self::assertSame(1, $store->countDue());
    }
}
