<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Infrastructure\Storage\Fields;
use Phil\TradeInBundle\Infrastructure\Storage\TradeInDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TradeInDocument::class)]
#[CoversClass(Fields::class)]
final class TradeInDocumentTest extends TestCase
{
    public function testEveryStatusReadsBackAsItWasWritten(): void
    {
        foreach ([TradeIns::quoted(), TradeIns::inspected(), TradeIns::paidInCash(), TradeIns::paidInCredit(), TradeIns::declined()] as $tradeIn) {
            $document = TradeInDocument::encode($tradeIn);

            self::assertEquals($tradeIn, TradeInDocument::decode('T-1', $document));
            self::assertSame($document, TradeInDocument::encode(TradeInDocument::decode('T-1', $document)));
        }
    }

    public function testTheDocumentOfAPaidTradeIn(): void
    {
        self::assertSame(
            '{"holder":"C-1","currency":"CAD","status":"paid","lines":[{"sku":"CARD-1","description":"Une carte « rare »","declared":"good","quantity":2,"quoted_unit":100,"inspected":"fair","accepted":1,"unit":60},{"sku":"BOX-1","description":"A box/set","declared":"like_new","quantity":1,"quoted_unit":1000,"inspected":"like_new","accepted":1,"unit":1000}],"quoted_at":"2026-12-01 10:00:00.000000","valid_until":"2026-12-15 10:00:00.000000","inspected_at":"2026-12-02 10:00:00.000000","payout":"cash","paid":1060,"seller":{"name":"Ada","document_kind":"Licence","document_number":"…5678","checked_by":"staff-1","checked_at":"2026-12-01 10:00:00.000000"},"decline_reason":null,"closed_at":"2026-12-02 11:00:00.000000"}',
            TradeInDocument::encode(TradeIns::paidInCash()),
        );
    }

    public function testMomentsAreWrittenInUtc(): void
    {
        self::assertSame('2026-12-01 15:00:00.123456', TradeInDocument::moment(new DateTimeImmutable('2026-12-01 10:00:00.123456', new DateTimeZone('America/Toronto'))));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedDocuments(): iterable
    {
        $paid = TradeInDocument::encode(TradeIns::paidInCash());
        $data = json_decode($paid, true, 4, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $with = static fn (string $search, string $replace): string => str_replace($search, $replace, $paid);

        yield 'not JSON' => ['{', 'A stored trade-in is not JSON: Syntax error'];
        yield 'too deep' => [str_repeat('[', 4).str_repeat(']', 4), 'A stored trade-in is not JSON: Maximum stack depth exceeded'];
        yield 'a list' => ['[1]', 'The trade-in of a stored trade-in is not an object.'];
        yield 'a number' => ['1', 'The trade-in of a stored trade-in is not an object.'];
        yield 'no holder' => ['{}', 'The trade-in.currency of a stored trade-in is not a string.'];
        yield 'an unknown currency' => [$with('"CAD"', '"XYZ"'), '"XYZ" is not a known ISO 4217 currency code.'];
        yield 'an unknown status' => [$with('"status":"paid"', '"status":"sold"'), 'A stored trade-in has an unknown status.'];
        yield 'an unknown payout' => [$with('"payout":"cash"', '"payout":"barter"'), 'A stored trade-in has an unknown payout.'];
        yield 'an unknown condition' => [$with('"declared":"good"', '"declared":"mint"'), '"mint" is not a condition.'];
        yield 'an unknown inspected condition' => [$with('"inspected":"fair"', '"inspected":"mint"'), '"mint" is not a condition.'];
        yield 'a moment without its microseconds' => [$with('"quoted_at":"2026-12-01 10:00:00.000000"', '"quoted_at":"2026-12-01 10:00:00"'), '"2026-12-01 10:00:00" is not a moment.'];
        yield 'a moment that does not exist' => [$with('"quoted_at":"2026-12-01 10:00:00.000000"', '"quoted_at":"2026-02-30 10:00:00.000000"'), '"2026-02-30 10:00:00.000000" is not a moment.'];
        yield 'a seller checked at no moment' => [$with('"checked_at":"2026-12-01 10:00:00.000000"', '"checked_at":"yesterday"'), '"yesterday" is not a moment.'];
        yield 'a closing at no moment' => [$with('"closed_at":"2026-12-02 11:00:00.000000"', '"closed_at":"later"'), '"later" is not a moment.'];
        yield 'an inspection at no moment' => [$with('"inspected_at":"2026-12-02 10:00:00.000000"', '"inspected_at":"later"'), '"later" is not a moment.'];
        yield 'a payment not an integer' => [$with('"paid":1060', '"paid":10.6'), 'The trade-in.paid of a stored trade-in is not an integer or null.'];
        yield 'a quantity not an integer' => [$with('"quantity":2', '"quantity":"2"'), 'The trade-in.lines.quantity of a stored trade-in is not an integer or null.'];
        yield 'lines an object' => [json_encode(['lines' => ['a' => []]] + $data, \JSON_THROW_ON_ERROR), 'The trade-in.lines of a stored trade-in is not a list.'];
        yield 'an amount out of range' => [$with('"unit":1000', '"unit":9223372036854775807'), 'The amount leaves the range of a native integer.'];
        yield 'a seller a list' => [json_encode(['seller' => ['Ada']] + $data, \JSON_THROW_ON_ERROR), 'The trade-in.seller of a stored trade-in is not an object.'];
        yield 'a state its rules refuse' => [$with('"status":"paid"', '"status":"quoted"'), 'A quoted trade-in is not stored this way.'];
    }

    #[DataProvider('refusedDocuments')]
    public function testARefusedDocument(string $document, string $message): void
    {
        $this->expectException(InvalidTradeIn::class);
        $this->expectExceptionMessageIs($message);

        TradeInDocument::decode('T-1', $document);
    }

    public function testTheFieldsOfAnObject(): void
    {
        $fields = new Fields(['name' => 'a', 'count' => 2, 'none' => null, 'list' => [['a' => 1]], 'strings' => ['x'], 'object' => ['k' => 'v']], 'root');

        self::assertSame('a', $fields->string('name'));
        self::assertNull($fields->optionalString('none'));
        self::assertNull($fields->optionalString('missing'));
        self::assertSame(2, $fields->int('count'));
        self::assertNull($fields->optionalInt('none'));
        self::assertSame('v', $fields->fields('object')->string('k'));
        self::assertNull($fields->optionalFields('none'));
        self::assertSame(1, $fields->list('list')[0]->int('a'));
        self::assertSame(['x'], $fields->strings('strings'));
        self::assertNull(new Fields([], 'root')->optionalString('a'));
    }

    /**
     * @return iterable<string, array{callable(Fields): mixed, string}>
     */
    public static function wrongFields(): iterable
    {
        yield 'a string missing' => [static fn (Fields $fields): string => $fields->string('missing'), 'The root.missing of a stored trade-in is not a string.'];
        yield 'a string that is a number' => [static fn (Fields $fields): ?string => $fields->optionalString('count'), 'The root.count of a stored trade-in is not a string or null.'];
        yield 'an integer missing' => [static fn (Fields $fields): int => $fields->int('missing'), 'The root.missing of a stored trade-in is not an integer.'];
        yield 'an object that is a list' => [static fn (Fields $fields): Fields => $fields->fields('strings'), 'The root.strings of a stored trade-in is not an object.'];
        yield 'a list that is an object' => [static fn (Fields $fields): array => $fields->list('object'), 'The root.object of a stored trade-in is not a list.'];
        yield 'a list missing' => [static fn (Fields $fields): array => $fields->list('missing'), 'The root.missing of a stored trade-in is not a list.'];
        yield 'a list of objects holding a string' => [static fn (Fields $fields): array => $fields->list('strings'), 'The root.strings of a stored trade-in is not an object.'];
        yield 'strings holding an object' => [static fn (Fields $fields): array => $fields->strings('list'), 'The root.list of a stored trade-in is not a list of strings.'];
    }

    /**
     * @param callable(Fields): mixed $read
     */
    #[DataProvider('wrongFields')]
    public function testAFieldOfTheWrongType(callable $read, string $message): void
    {
        $this->expectException(InvalidTradeIn::class);
        $this->expectExceptionMessageIs($message);

        $read(new Fields(['count' => 2, 'list' => [['a' => 1]], 'strings' => ['x'], 'object' => ['k' => 'v']], 'root'));
    }
}
