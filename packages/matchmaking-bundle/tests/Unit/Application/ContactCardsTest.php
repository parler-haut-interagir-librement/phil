<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Application;

use Override;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Application\ContactCards;
use Phil\MatchmakingBundle\Application\ContactCodeSigner;
use Phil\MatchmakingBundle\Domain\ContactCode;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\Contract\ContactExchanges;
use Phil\MatchmakingBundle\Domain\Event\ContactsExchanged;
use Phil\MatchmakingBundle\Domain\Exception\ExchangeRefused;
use Phil\MatchmakingBundle\Domain\Exception\IdentifierTaken;
use Phil\MatchmakingBundle\Domain\Exception\InvalidContactCode;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\Exception\ParticipationRefused;
use Phil\MatchmakingBundle\Domain\Exception\UnknownExchange;
use Phil\MatchmakingBundle\Domain\ExchangeId;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryContactExchanges;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\Members;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ContactCards::class)]
#[CoversClass(ContactsExchanged::class)]
#[CoversClass(UnknownExchange::class)]
#[CoversClass(IdentifierTaken::class)]
#[UsesClass(ContactCode::class)]
#[UsesClass(ContactCodeSigner::class)]
#[UsesClass(ContactExchange::class)]
#[UsesClass(ExchangeId::class)]
#[UsesClass(InMemoryContactExchanges::class)]
final class ContactCardsTest extends TestCase
{
    private const string SECRET = 'the secret of the site, long enough';

    private const string URL = 'https://example.com/contact';

    private MockClock $clock;

    private InMemoryContactExchanges $exchanges;

    private Members $members;

    private RecordingEvents $events;

    private ContactCards $cards;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-09T12:00:00Z');
        $this->exchanges = new InMemoryContactExchanges();
        $this->members = new Members();
        $this->events = new RecordingEvents();
        $this->cards = $this->cards();
    }

    public function testACodeOffersAContactForFifteenMinutesByDefault(): void
    {
        $code = $this->cards->offer(MemberId::of('ann'));

        self::assertSame($this->clock->now()->modify('+15 minutes')->getTimestamp(), $this->signer()->verify($code)->expiresAt->getTimestamp());
        self::assertSame(
            $this->clock->now()->modify('+90 minutes')->getTimestamp(),
            $this->signer()->verify($this->cards(90)->offer(MemberId::of('ann')))->expiresAt->getTimestamp(),
        );
    }

    public function testACodeLivesFifteenMinutesUnlessConfigured(): void
    {
        $cards = new ContactCards($this->exchanges, $this->members, $this->members, $this->events, $this->clock, $this->signer());

        self::assertSame($this->clock->now()->getTimestamp() + 900, $this->signer()->verify($cards->offer(MemberId::of('ann')))->expiresAt->getTimestamp());
    }

    public function testAListShowsTwentyExchangesByDefault(): void
    {
        for ($i = 0; $i < 21; ++$i) {
            $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-'.$i), MemberId::of('m'.$i));
        }

        self::assertCount(20, $this->cards->exchangesOf(MemberId::of('ann')));
    }

    public function testAMemberRefusedOffersNoCode(): void
    {
        $this->members->refused = ['kid'];

        $this->expectException(ParticipationRefused::class);

        $this->cards->offer(MemberId::of('kid'));
    }

    public function testScanningACodeExchangesContactsBothWays(): void
    {
        $code = $this->cards->offer(MemberId::of('ann'));

        $exchange = $this->cards->exchange($code, ExchangeId::of('X-1'), MemberId::of('zoe'));

        self::assertSame('ann', $exchange->offerer->value);
        self::assertSame('zoe', $exchange->scanner->value);
        self::assertEquals($this->clock->now(), $exchange->at);
        self::assertSame($exchange, $this->exchanges->get(ExchangeId::of('X-1')));
        self::assertEquals([new ContactsExchanged('X-1', 'ann', 'zoe')], $this->events->dispatched);
        self::assertTrue($this->cards->mayShowContact(MemberId::of('zoe'), MemberId::of('ann')));
        self::assertTrue($this->cards->mayShowContact(MemberId::of('ann'), MemberId::of('zoe')));
        self::assertFalse($this->cards->mayShowContact(MemberId::of('bob'), MemberId::of('ann')));
    }

    public function testScanningTheSameMemberAgainGivesBackTheirExchange(): void
    {
        $first = $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('zoe'));

        $again = $this->cards->exchange($this->cards->offer(MemberId::of('zoe')), ExchangeId::of('X-2'), MemberId::of('ann'));

        self::assertSame($first, $again);
        self::assertNull($this->exchanges->get(ExchangeId::of('X-2')));
        self::assertCount(1, $this->events->dispatched);
    }

    public function testAnExchangeNeverReplacesTheOneOfOtherMembers(): void
    {
        $first = $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('zoe'));

        try {
            $this->cards->exchange($this->cards->offer(MemberId::of('bob')), ExchangeId::of('X-1'), MemberId::of('cid'));
            self::fail('An exchange took the identifier of another.');
        } catch (IdentifierTaken $identifierTaken) {
            self::assertSame('The identifier "X-1" is already taken.', $identifierTaken->getMessage());
        }

        self::assertSame($first, $this->exchanges->get(ExchangeId::of('X-1')));
        self::assertFalse($this->cards->mayShowContact(MemberId::of('bob'), MemberId::of('cid')));
        self::assertCount(1, $this->events->dispatched);
    }

    public function testAnExchangeAlreadySharedIsNotWrittenAgain(): void
    {
        $first = $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('zoe'));
        $exchanges = $this->createMock(ContactExchanges::class);
        $exchanges->method('between')->willReturn($first);
        $exchanges->expects(self::never())->method('add');
        $cards = new ContactCards($exchanges, $this->members, $this->members, $this->events, $this->clock, $this->signer());

        self::assertSame($first, $cards->exchange($cards->offer(MemberId::of('ann')), ExchangeId::of('X-2'), MemberId::of('zoe')));
    }

    public function testTwoScansOfAPairAtTheSameInstantShareTheFirstExchange(): void
    {
        $first = $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('zoe'));
        $racing = self::createStub(ContactExchanges::class);
        $racing->method('between')->willReturn(null, $first);
        $racing->method('add')->willReturnCallback($this->exchanges->add(...));
        $cards = new ContactCards($racing, $this->members, $this->members, $this->events, $this->clock, $this->signer());

        self::assertSame($first, $cards->exchange($cards->offer(MemberId::of('zoe')), ExchangeId::of('X-2'), MemberId::of('ann')));
        self::assertCount(1, $this->events->dispatched);
    }

    public function testAnExpiredOrForgedCodeExchangesNothing(): void
    {
        $code = $this->cards->offer(MemberId::of('ann'));
        $this->clock->modify('+15 minutes');

        try {
            $this->cards->exchange($code, ExchangeId::of('X-1'), MemberId::of('zoe'));
            self::fail('An expired code exchanged contacts.');
        } catch (InvalidContactCode) {
        }

        $other = new ContactCards($this->exchanges, $this->members, $this->members, $this->events, $this->clock, new ContactCodeSigner('another secret, long enough too', self::URL, $this->clock));

        try {
            $other->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('zoe'));
            self::fail('A code of another site exchanged contacts.');
        } catch (InvalidContactCode) {
        }

        self::assertNull($this->exchanges->get(ExchangeId::of('X-1')));
    }

    public function testAMemberDoesNotScanTheirOwnCode(): void
    {
        $this->expectExceptionObject(ExchangeRefused::because('A member does not exchange contacts with themselves.'));

        $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('ann'));
    }

    #[TestWith(['ann'])]
    #[TestWith(['zoe'])]
    public function testBothMembersMustStillTakePart(string $refused): void
    {
        $code = $this->cards->offer(MemberId::of('ann'));
        $this->members->refused = [$refused];

        try {
            $this->cards->exchange($code, ExchangeId::of('X-1'), MemberId::of('zoe'));
            self::fail('A member refused exchanged contacts.');
        } catch (ParticipationRefused $participationRefused) {
            self::assertStringContainsString('"'.$refused.'"', $participationRefused->getMessage());
        }

        self::assertNull($this->exchanges->get(ExchangeId::of('X-1')));
    }

    #[TestWith(['ann', 'zoe'])]
    #[TestWith(['zoe', 'ann'])]
    public function testABlockEitherWayRefusesTheExchangeAlike(string $blocker, string $blocked): void
    {
        $code = $this->cards->offer(MemberId::of('ann'));
        $this->members->blocks = [[$blocker, $blocked]];

        try {
            $this->cards->exchange($code, ExchangeId::of('X-1'), MemberId::of('zoe'));
            self::fail('Blocked members exchanged contacts.');
        } catch (ExchangeRefused $exchangeRefused) {
            self::assertSame('These members cannot exchange contacts.', $exchangeRefused->getMessage());
        }

        self::assertSame([], $this->events->dispatched);
    }

    public function testABlockAfterTheExchangeHidesTheContact(): void
    {
        $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('zoe'));
        $this->members->blocks = [['zoe', 'ann']];

        self::assertFalse($this->cards->mayShowContact(MemberId::of('ann'), MemberId::of('zoe')));
    }

    public function testAMemberNeverExchangedWithThemselves(): void
    {
        $this->exchanges->save(ContactExchange::between(ExchangeId::of('X-1'), MemberId::of('ann'), MemberId::of('zoe'), $this->clock->now()));

        self::assertFalse($this->cards->mayShowContact(MemberId::of('ann'), MemberId::of('ann')));
    }

    public function testEachMemberAnnotatesTheirSide(): void
    {
        $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('zoe'));

        $exchange = $this->cards->annotate(ExchangeId::of('X-1'), MemberId::of('zoe'), 'Met at the board game night.');

        self::assertSame('Met at the board game night.', $exchange->noteOf(MemberId::of('zoe')));
        self::assertSame($exchange, $this->exchanges->get(ExchangeId::of('X-1')));
        self::assertNull($exchange->noteOf(MemberId::of('ann')));
    }

    public function testEitherMemberForgetsTheExchangeForBoth(): void
    {
        $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-1'), MemberId::of('zoe'));

        try {
            $this->cards->forget(ExchangeId::of('X-1'), MemberId::of('bob'));
            self::fail('A member outside the exchange forgot it.');
        } catch (ExchangeRefused $exchangeRefused) {
            self::assertSame('The member "bob" is not part of this exchange.', $exchangeRefused->getMessage());
        }

        $this->cards->forget(ExchangeId::of('X-1'), MemberId::of('zoe'));

        self::assertNull($this->exchanges->get(ExchangeId::of('X-1')));
        self::assertFalse($this->cards->mayShowContact(MemberId::of('ann'), MemberId::of('zoe')));
    }

    public function testAnUnknownExchangeIsNeitherAnnotatedNorForgotten(): void
    {
        foreach ([
            fn (): mixed => $this->cards->annotate(ExchangeId::of('X-9'), MemberId::of('ann'), 'Hello'),
            fn () => $this->cards->forget(ExchangeId::of('X-9'), MemberId::of('ann')),
        ] as $step) {
            try {
                $step();
                self::fail('An unknown exchange was changed.');
            } catch (UnknownExchange $unknownExchange) {
                self::assertSame('No exchange of contacts has the identifier "X-9".', $unknownExchange->getMessage());
            }
        }
    }

    public function testTheExchangesOfAMemberAreListedNewestFirstWithinALimitCheckedAgain(): void
    {
        foreach (['bob', 'cid', 'dan'] as $index => $scanner) {
            $this->cards->exchange($this->cards->offer(MemberId::of('ann')), ExchangeId::of('X-'.$index), MemberId::of($scanner));
            $this->clock->modify('+1 minute');
        }

        self::assertSame(['X-2', 'X-1', 'X-0'], $this->ids($this->cards->exchangesOf(MemberId::of('ann'))));
        self::assertSame(['X-2', 'X-1'], $this->ids($this->cards->exchangesOf(MemberId::of('ann'), 2)));
        self::assertSame(['X-0'], $this->ids($this->cards->exchangesOf(MemberId::of('bob'))));

        $loose = new readonly class($this->exchanges) implements ContactExchanges {
            public function __construct(private InMemoryContactExchanges $inner)
            {
            }

            #[Override]
            public function add(ContactExchange $exchange): bool
            {
                return false;
            }

            #[Override]
            public function save(ContactExchange $exchange): void
            {
            }

            #[Override]
            public function get(ExchangeId $id): ?ContactExchange
            {
                return null;
            }

            #[Override]
            public function between(MemberId $one, MemberId $other): ?ContactExchange
            {
                return null;
            }

            #[Override]
            public function of(MemberId $member, int $limit): iterable
            {
                return $this->inner->of(MemberId::of('ann'), 100);
            }

            #[Override]
            public function delete(ExchangeId $id): void
            {
            }
        };
        $cards = new ContactCards($loose, $this->members, $this->members, $this->events, $this->clock, $this->signer());

        self::assertSame(['X-1'], $this->ids($cards->exchangesOf(MemberId::of('cid'))));
        self::assertSame(['X-2', 'X-1'], $this->ids($cards->exchangesOf(MemberId::of('ann'), 2)));
    }

    #[TestWith([1])]
    #[TestWith([100])]
    public function testTheListLimitIsKeptWithinBounds(int $limit): void
    {
        self::assertSame([], $this->cards->exchangesOf(MemberId::of('ann'), $limit));
    }

    #[TestWith([0])]
    #[TestWith([101])]
    public function testAListLimitOutOfBoundsIsRefused(int $limit): void
    {
        $this->expectExceptionObject(InvalidQuery::because(\sprintf('A list shows 1 to 100 exchanges; %d is out of bounds.', $limit)));

        $this->cards->exchangesOf(MemberId::of('ann'), $limit);
    }

    #[TestWith([1])]
    #[TestWith([1440])]
    public function testTheLifetimeOfACodeIsKeptWithinBounds(int $minutes): void
    {
        $code = $this->cards($minutes)->offer(MemberId::of('ann'));

        self::assertSame($this->clock->now()->getTimestamp() + 60 * $minutes, $this->signer()->verify($code)->expiresAt->getTimestamp());
    }

    #[TestWith([0])]
    #[TestWith([1441])]
    public function testALifetimeOutOfBoundsIsRefused(int $minutes): void
    {
        $this->expectExceptionObject(InvalidQuery::because(\sprintf('A contact code lives 1 to 1440 minutes; %d is out of bounds.', $minutes)));

        $this->cards($minutes);
    }

    private function cards(int $minutes = 15): ContactCards
    {
        return new ContactCards($this->exchanges, $this->members, $this->members, $this->events, $this->clock, $this->signer(), $minutes);
    }

    /**
     * @param list<ContactExchange> $exchanges
     *
     * @return list<string>
     */
    private function ids(array $exchanges): array
    {
        return array_map(static fn (ContactExchange $exchange): string => $exchange->id->value, $exchanges);
    }

    private function signer(): ContactCodeSigner
    {
        return new ContactCodeSigner(self::SECRET, self::URL, $this->clock);
    }

    public function testACodeLivesFifteenMinutesWhenTheClocksGoBack(): void
    {
        $this->clock = new MockClock('2026-11-01 01:45:00', 'America/Toronto');

        self::assertSame($this->clock->now()->getTimestamp() + 900, $this->signer()->verify($this->cards()->offer(MemberId::of('ann')))->expiresAt->getTimestamp());
    }
}
