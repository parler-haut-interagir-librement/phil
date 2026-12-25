<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;
use Phil\MatchmakingBundle\Domain\ExchangeId;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalContactExchanges;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\StoredRows;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\InsertCountingConnection;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\MatchmakingDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalContactExchanges::class)]
#[UsesClass(MatchmakingTables::class)]
#[UsesClass(StoredRows::class)]
#[UsesClass(StoredRowUnreadable::class)]
#[UsesClass(ContactExchange::class)]
#[UsesClass(ExchangeId::class)]
final class DbalContactExchangesTest extends TestCase
{
    private const string PREFIX = 'app_partners_';

    private const string TABLE = 'app_partners_contact_exchange';

    private DateTimeImmutable $at;

    private InsertCountingConnection $connection;

    private DbalContactExchanges $store;

    #[Override]
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $this->connection = MatchmakingDatabase::connect(self::PREFIX);
        $this->store = new DbalContactExchanges($this->connection, self::PREFIX);
    }

    public function testAnExchangeComesBackWithItsNotes(): void
    {
        $exchange = $this->exchange('X-1', 'ann', 'bob')
            ->annotated(MemberId::of('ann'), 'Plays a « bard »')
            ->annotated(MemberId::of('bob'), str_repeat('é', ContactExchange::MAX_NOTE_LENGTH));
        $this->store->save($exchange);
        $read = $this->store->get(ExchangeId::of('X-1'));

        self::assertNotNull($read);
        self::assertSame('X-1', $read->id->value);
        self::assertSame('ann', $read->offerer->value);
        self::assertSame('bob', $read->scanner->value);
        self::assertEquals($this->at, $read->at);
        self::assertSame('Plays a « bard »', $read->noteOf(MemberId::of('ann')));
        self::assertSame(str_repeat('é', ContactExchange::MAX_NOTE_LENGTH), $read->noteOf(MemberId::of('bob')));
        self::assertNull($this->store->get(ExchangeId::of('X-2')));
    }

    public function testAnExchangeWithoutNotesComesBackWithout(): void
    {
        $this->store->save($this->exchange('X-1', 'ann', 'bob'));
        $read = $this->store->get(ExchangeId::of('X-1'));

        self::assertNull($read?->noteOf(MemberId::of('ann')));
        self::assertNull($read?->noteOf(MemberId::of('bob')));
    }

    public function testASaveReplacesTheNotes(): void
    {
        $this->store->save($this->exchange('X-1', 'ann', 'bob')->annotated(MemberId::of('ann'), 'First'));
        $this->store->save($this->exchange('X-1', 'ann', 'bob'));

        self::assertSame(1, $this->connection->inserts);
        self::assertNull($this->store->get(ExchangeId::of('X-1'))?->noteOf(MemberId::of('ann')));
    }

    public function testTheExchangeBetweenTwoMembersIsFoundWhicheverOffered(): void
    {
        $this->store->save($this->exchange('X-1', 'bob', 'ann'));
        $this->store->save($this->exchange('X-2', 'ann', 'cat'));

        self::assertSame('X-1', $this->store->between(MemberId::of('ann'), MemberId::of('bob'))?->id->value);
        self::assertSame('X-1', $this->store->between(MemberId::of('bob'), MemberId::of('ann'))?->id->value);
        self::assertSame('X-2', $this->store->between(MemberId::of('cat'), MemberId::of('ann'))?->id->value);
        self::assertNull($this->store->between(MemberId::of('bob'), MemberId::of('cat')));
    }

    public function testAPairKeepsTheFirstExchangeSaved(): void
    {
        $this->store->save($this->exchange('X-1', 'ann', 'bob'));
        $this->store->save($this->exchange('X-2', 'bob', 'ann'));

        self::assertNull($this->store->get(ExchangeId::of('X-2')));
        self::assertSame('X-1', $this->store->between(MemberId::of('ann'), MemberId::of('bob'))?->id->value);
    }

    public function testAnAddedExchangeReplacesNeitherAnIdentifierNorAPair(): void
    {
        self::assertTrue($this->store->add($this->exchange('X-1', 'ann', 'bob')));
        self::assertFalse($this->store->add($this->exchange('X-1', 'cat', 'dan')));
        self::assertFalse($this->store->add($this->exchange('X-2', 'bob', 'ann')));

        self::assertSame('ann', $this->store->get(ExchangeId::of('X-1'))?->offerer->value);
        self::assertNull($this->store->between(MemberId::of('cat'), MemberId::of('dan')));
        self::assertNull($this->store->get(ExchangeId::of('X-2')));
    }

    public function testTheExchangesOfAMemberComeNewestFirstUpToTheLimit(): void
    {
        $this->store->save($this->exchange('X-1', 'ann', 'bob'));
        $this->store->save($this->exchange('X-2', 'cat', 'ann', '+2 hours'));
        $this->store->save($this->exchange('X-0', 'ann', 'dan', '+2 hours'));
        $this->store->save($this->exchange('X-3', 'bob', 'cat', '+3 hours'));

        self::assertSame(['X-0', 'X-2', 'X-1'], $this->ids($this->store->of(MemberId::of('ann'), 10)));
        self::assertSame(['X-0', 'X-2'], $this->ids($this->store->of(MemberId::of('ann'), 2)));
        self::assertSame(['X-3', 'X-2'], $this->ids($this->store->of(MemberId::of('cat'), 10)));
    }

    public function testAnExchangeIsDeletedForBoth(): void
    {
        $this->store->save($this->exchange('X-1', 'ann', 'bob'));
        $this->store->save($this->exchange('X-2', 'ann', 'cat'));
        $this->store->delete(ExchangeId::of('X-1'));

        self::assertNull($this->store->get(ExchangeId::of('X-1')));
        self::assertNull($this->store->between(MemberId::of('ann'), MemberId::of('bob')));
        self::assertNotNull($this->store->get(ExchangeId::of('X-2')));
    }

    public function testTheDefaultPrefix(): void
    {
        $store = new DbalContactExchanges(MatchmakingDatabase::connect());
        $store->save($this->exchange('X-1', 'ann', 'bob'));

        self::assertNotNull($store->get(ExchangeId::of('X-1')));
    }

    public function testAnInstantTheBundleDidNotWriteIsRefused(): void
    {
        $this->store->save($this->exchange('X-1', 'ann', 'bob'));
        $this->connection->update(self::TABLE, ['exchanged_at' => 'now'], ['id' => 'X-1']);

        $this->expectExceptionObject(StoredRowUnreadable::column(self::TABLE, 'exchanged_at'));

        $this->store->get(ExchangeId::of('X-1'));
    }

    public function testAnIdentifierTheBundleRefusesKeepsTheReason(): void
    {
        $this->store->save($this->exchange('X-1', 'ann', 'bob'));
        $this->connection->update(self::TABLE, ['id' => '-X'], ['id' => 'X-1']);

        try {
            $this->store->between(MemberId::of('ann'), MemberId::of('bob'));
            self::fail('The exchange was read.');
        } catch (StoredRowUnreadable $storedRowUnreadable) {
            self::assertSame('A row of "app_partners_contact_exchange" holds values matchmaking does not write.', $storedRowUnreadable->getMessage());
            self::assertInstanceOf(InvalidQuery::class, $storedRowUnreadable->getPrevious());
        }
    }

    public function testAMemberTheBundleRefusesIsRefused(): void
    {
        $this->store->save($this->exchange('X-1', 'ann', 'bob'));
        $this->connection->update(self::TABLE, ['scanner' => '-bob'], ['id' => 'X-1']);

        $this->expectExceptionObject(new StoredRowUnreadable('A row of "app_partners_contact_exchange" holds values matchmaking does not write.'));

        $this->store->get(ExchangeId::of('X-1'));
    }

    private function exchange(string $id, string $offerer, string $scanner, string $later = '+0 seconds'): ContactExchange
    {
        return ContactExchange::between(ExchangeId::of($id), MemberId::of($offerer), MemberId::of($scanner), $this->at->modify($later));
    }

    /**
     * @param iterable<ContactExchange> $exchanges
     *
     * @return list<string>
     */
    private function ids(iterable $exchanges): array
    {
        $ids = [];

        foreach ($exchanges as $exchange) {
            $ids[] = $exchange->id->value;
        }

        return $ids;
    }
}
