<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\Exception\ExchangeRefused;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\ExchangeId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContactExchange::class)]
#[CoversClass(ExchangeId::class)]
#[CoversClass(ExchangeRefused::class)]
#[CoversClass(InvalidQuery::class)]
final class ContactExchangeTest extends TestCase
{
    public function testAnExchangeJoinsTwoMembers(): void
    {
        $at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $exchange = ContactExchange::between(ExchangeId::of('X-1'), MemberId::of('ann'), MemberId::of('zoe'), $at);

        self::assertSame('X-1', $exchange->id->value);
        self::assertSame('ann', $exchange->offerer->value);
        self::assertSame('zoe', $exchange->scanner->value);
        self::assertSame($at, $exchange->at);
        self::assertTrue($exchange->involves(MemberId::of('ann')));
        self::assertTrue($exchange->involves(MemberId::of('zoe')));
        self::assertFalse($exchange->involves(MemberId::of('bob')));
        self::assertSame('zoe', $exchange->partnerOf(MemberId::of('ann'))->value);
        self::assertSame('ann', $exchange->partnerOf(MemberId::of('zoe'))->value);
        self::assertNull($exchange->noteOf(MemberId::of('ann')));
        self::assertNull($exchange->noteOf(MemberId::of('zoe')));
    }

    public function testEachNoteIsItsAuthorsAlone(): void
    {
        $exchange = $this->exchange()
            ->annotated(MemberId::of('ann'), '  Plays bass; met at the jam.  ')
            ->annotated(MemberId::of('zoe'), 'Runs a Tuesday table.');

        self::assertSame('Plays bass; met at the jam.', $exchange->noteOf(MemberId::of('ann')));
        self::assertSame('Runs a Tuesday table.', $exchange->noteOf(MemberId::of('zoe')));

        $cleared = $exchange->annotated(MemberId::of('zoe'), '   ');

        self::assertNull($cleared->noteOf(MemberId::of('zoe')));
        self::assertSame('Plays bass; met at the jam.', $cleared->noteOf(MemberId::of('ann')));
        self::assertNull($exchange->annotated(MemberId::of('ann'), '')->noteOf(MemberId::of('ann')));
        self::assertSame('Runs a Tuesday table.', $exchange->annotated(MemberId::of('ann'), '')->noteOf(MemberId::of('zoe')));
    }

    public function testARestoredExchangeKeepsItsNotes(): void
    {
        $exchange = ContactExchange::restore(ExchangeId::of('X-1'), MemberId::of('ann'), MemberId::of('zoe'), new DateTimeImmutable(), 'mine', 'theirs');

        self::assertSame('mine', $exchange->noteOf(MemberId::of('ann')));
        self::assertSame('theirs', $exchange->noteOf(MemberId::of('zoe')));
    }

    public function testANoteHoldsFiveHundredCharacters(): void
    {
        $note = str_repeat('é', 500);

        self::assertSame($note, $this->exchange()->annotated(MemberId::of('ann'), $note)->noteOf(MemberId::of('ann')));

        $this->expectExceptionObject(ExchangeRefused::because('A note holds at most 500 characters.'));

        $this->exchange()->annotated(MemberId::of('ann'), $note.'é');
    }

    public function testAMemberOutsideTheExchangeHasNoPartnerNorNote(): void
    {
        foreach ([
            fn (): mixed => $this->exchange()->partnerOf(MemberId::of('bob')),
            fn (): mixed => $this->exchange()->noteOf(MemberId::of('bob')),
            fn (): mixed => $this->exchange()->annotated(MemberId::of('bob'), 'Hello'),
        ] as $step) {
            try {
                $step();
                self::fail('A member outside the exchange read it.');
            } catch (ExchangeRefused $exchangeRefused) {
                self::assertSame('The member "bob" is not part of this exchange.', $exchangeRefused->getMessage());
            }
        }
    }

    #[TestWith(['X-1'])]
    #[TestWith(['01JF:a.b_c-d'])]
    public function testAnExchangeIdentifierIsKept(string $id): void
    {
        self::assertSame($id, ExchangeId::of($id)->value);
        self::assertTrue(ExchangeId::of($id)->equals(ExchangeId::of($id)));
        self::assertFalse(ExchangeId::of($id)->equals(ExchangeId::of('other')));
        self::assertSame(64, \strlen(ExchangeId::of(str_repeat('a', 64))->value));
    }

    #[TestWith([''])]
    #[TestWith(['-x'])]
    #[TestWith(['x~y'])]
    #[TestWith(["x\n"])]
    public function testABadExchangeIdentifierIsRefused(string $id): void
    {
        $this->expectExceptionObject(InvalidQuery::because('An identifier is 1 to 64 ASCII letters, digits, ".", "_", ":" or "-".'));

        ExchangeId::of($id);
    }

    public function testAnExchangeIdentifierHasAtMostSixtyFourBytes(): void
    {
        $this->expectException(InvalidQuery::class);

        ExchangeId::of(str_repeat('a', 65));
    }

    private function exchange(): ContactExchange
    {
        return ContactExchange::between(ExchangeId::of('X-1'), MemberId::of('ann'), MemberId::of('zoe'), new DateTimeImmutable('2026-12-09T12:00:00Z'));
    }
}
