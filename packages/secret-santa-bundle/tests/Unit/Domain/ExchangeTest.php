<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\SecretSanta\Draw;
use Phil\SecretSantaBundle\Domain\Exception\InvalidRequest;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;
use Phil\SecretSantaBundle\Domain\Exchange\Exchange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Exchange::class)]
#[CoversClass(InvalidRequest::class)]
final class ExchangeTest extends TestCase
{
    public function testTheParticipantsAreKeptOnceInByteOrder(): void
    {
        $exchange = new Exchange('noel', 'olivia', ['chloe', 'Ana', 'ben', '10', '9'], Delivery::ByPost, new DateTimeImmutable('2026-12-10'));

        self::assertSame(['10', '9', 'Ana', 'ben', 'chloe'], $exchange->participants);
        self::assertTrue($exchange->takesPart('Ana'));
        self::assertFalse($exchange->takesPart('ana'));
        self::assertFalse($exchange->takesPart('olivia'));
        self::assertFalse($exchange->isDrawn());
        self::assertTrue(new Exchange('noel', 'olivia', ['a', 'b'], Delivery::InPerson, null, 'v1.x')->isDrawn());
    }

    public function testTheBoundsOfAnExchangeAreAccepted(): void
    {
        $id = str_repeat('é', 127).'e';
        $many = array_map(static fn (int $i): string => "p{$i}", range(1, Draw::MAX_PARTICIPANTS));

        self::assertSame($id, new Exchange($id, $id, ['a', 'b'], Delivery::InPerson)->id);
        self::assertCount(Draw::MAX_PARTICIPANTS, new Exchange('noel', 'olivia', $many, Delivery::InPerson)->participants);
    }

    /**
     * @return iterable<string, array{string, string, array<array-key, mixed>, Delivery, ?DateTimeImmutable, string}>
     */
    public static function invalid(): iterable
    {
        $identifier = 'An identifier is 1 to 255 bytes of UTF-8 without control characters.';
        $count = \sprintf('An exchange has from 2 to %d participants.', Draw::MAX_PARTICIPANTS);

        yield 'empty identifier' => ['', 'olivia', ['a', 'b'], Delivery::InPerson, null, $identifier];
        yield 'long identifier' => [str_repeat('a', 256), 'olivia', ['a', 'b'], Delivery::InPerson, null, $identifier];
        yield 'control character' => ["no\nel", 'olivia', ['a', 'b'], Delivery::InPerson, null, $identifier];
        yield 'delete' => ["no\x7Fel", 'olivia', ['a', 'b'], Delivery::InPerson, null, $identifier];
        yield 'not UTF-8' => ["no\xC3", 'olivia', ['a', 'b'], Delivery::InPerson, null, $identifier];
        yield 'bad organizer' => ['noel', '', ['a', 'b'], Delivery::InPerson, null, $identifier];
        yield 'bad participant' => ['noel', 'olivia', ['a', ''], Delivery::InPerson, null, $identifier];
        yield 'one participant' => ['noel', 'olivia', ['a'], Delivery::InPerson, null, $count];
        yield 'too many' => ['noel', 'olivia', array_map(static fn (int $i): string => "p{$i}", range(0, Draw::MAX_PARTICIPANTS)), Delivery::InPerson, null, $count];
        yield 'twice' => ['noel', 'olivia', ['a', 'b', 'a'], Delivery::InPerson, null, 'Each participant is an identifier, given once.'];
        yield 'not a string' => ['noel', 'olivia', ['a', 2], Delivery::InPerson, null, 'Each participant is an identifier, given once.'];
        yield 'address time in person' => ['noel', 'olivia', ['a', 'b'], Delivery::InPerson, new DateTimeImmutable(), 'An exchange in person asks for no address.'];
    }

    /**
     * @param array<array-key, mixed> $participants
     */
    #[DataProvider('invalid')]
    public function testAnInvalidExchangeIsRefused(string $id, string $organizer, array $participants, Delivery $delivery, ?DateTimeImmutable $from, string $message): void
    {
        $this->expectExceptionObject(InvalidRequest::because($message));

        new Exchange($id, $organizer, $participants, $delivery, $from);
    }
}
