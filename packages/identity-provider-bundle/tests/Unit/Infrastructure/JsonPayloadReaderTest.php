<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\RowKind;
use Phil\IdentityProviderBundle\Infrastructure\Audit\JsonPayloadReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The default reader of the recent activity: a JSON object read back, its scalar fields by name, its nested values
 * left out, and anything else — another encoding, a list, a payload nested deeper, an oversized one — read as no
 * fields at all.
 */
#[CoversClass(JsonPayloadReader::class)]
final class JsonPayloadReaderTest extends TestCase
{
    public function testAFlatObjectGivesItsFields(): void
    {
        self::assertSame(
            ['action' => 'identity.session.opened', 'device' => 'Firefox on Linux', 'risky' => false, 'count' => 2, 'score' => 0.5, 'client' => null],
            new JsonPayloadReader()->fields($this->row('{"action":"identity.session.opened","device":"Firefox on Linux","risky":false,"count":2,"score":0.5,"client":null}')),
        );
    }

    public function testAnEmptyObjectGivesNoFields(): void
    {
        self::assertSame([], new JsonPayloadReader()->fields($this->row('{}')));
    }

    public function testANumericNameAndANestedValueAreLeftOut(): void
    {
        self::assertSame(['session' => 's1', 'client' => null], new JsonPayloadReader()->fields($this->row('{"7":"x","session":"s1","device":{"name":"Firefox"},"client":null,"methods":["pwd"]}')));
    }

    public function testAPayloadAtTheLimitIsRead(): void
    {
        $payload = '{"session":"'.str_repeat('a', JsonPayloadReader::MAX_BYTES - 14).'"}';
        self::assertSame(JsonPayloadReader::MAX_BYTES, \strlen($payload));

        self::assertSame(['session' => str_repeat('a', JsonPayloadReader::MAX_BYTES - 14)], new JsonPayloadReader()->fields($this->row($payload)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'another encoding' => ['session=s1'];
        yield 'a scalar' => ['"s1"'];
        yield 'a list' => ['["s1","s2"]'];
        yield 'nested deeper' => ['{"session":{"id":{"value":"s1"}}}'];
        yield 'past the limit' => ['{"session":"'.str_repeat('a', JsonPayloadReader::MAX_BYTES - 13).'"}'];
    }

    #[DataProvider('unreadable')]
    public function testAnythingElseIsNotRead(string $payload): void
    {
        self::assertNull(new JsonPayloadReader()->fields($this->row($payload)));
    }

    private function row(string $payload): AuditRow
    {
        return AuditRow::append(null, 'identity', RowKind::Event, new DateTimeImmutable('2026-11-10 09:00:00'), 'v1', $payload);
    }
}
