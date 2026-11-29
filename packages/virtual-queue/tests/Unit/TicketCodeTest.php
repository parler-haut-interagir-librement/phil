<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Tests\Unit;

use DateTimeImmutable;
use Phil\VirtualQueue\Ticket;
use Phil\VirtualQueue\TicketCode;
use Phil\VirtualQueue\TicketStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TicketCode::class)]
final class TicketCodeTest extends TestCase
{
    public function testGeneratedCodesUseTheWholeAlphabetAndAreValidTicketIdentifiers(): void
    {
        $seen = [];

        for ($i = 0; $i < 400; ++$i) {
            $code = TicketCode::generate();

            self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{10}$/D', $code);
            self::assertSame($code, TicketCode::normalize($code));
            self::assertSame($code, new Ticket($code, 1, 1, null, TicketStatus::Waiting, new DateTimeImmutable('@0'))->id);
            $seen += array_fill_keys(str_split($code), true);
        }

        self::assertCount(32, $seen);
        self::assertNotSame(TicketCode::generate(), TicketCode::generate());
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideInputs(): iterable
    {
        yield 'as generated' => ['7KQ2MXW9PD', '7KQ2MXW9PD'];
        yield 'formatted, lowercase' => ['7kq2m-xw9pd', '7KQ2MXW9PD'];
        yield 'spaces' => [' 7KQ2M XW9PD ', '7KQ2MXW9PD'];
        yield 'look-alikes' => ['OIL0011ABC', '0110011ABC'];
        yield 'lowercase look-alikes' => ['oil0011abc', '0110011ABC'];
        yield 'too short' => ['7KQ2MXW9P', null];
        yield 'too long' => ['7KQ2MXW9PDA', null];
        yield 'U is not in the alphabet' => ['7KQ2MXW9PU', null];
        yield 'other character' => ['7KQ2MXW9P_', null];
        yield 'empty' => ['', null];
        yield 'at the input limit' => [str_repeat('-', 22).'7KQ2MXW9PD', '7KQ2MXW9PD'];
        yield 'beyond the input limit' => [str_repeat('-', 23).'7KQ2MXW9PD', null];
    }

    #[DataProvider('provideInputs')]
    public function testNormalize(string $input, ?string $expected): void
    {
        self::assertSame($expected, TicketCode::normalize($input));
    }

    public function testFormat(): void
    {
        self::assertSame('7KQ2M-XW9PD', TicketCode::format('7KQ2MXW9PD'));
        self::assertSame('7KQ2MXW9PD', TicketCode::normalize(TicketCode::format('7KQ2MXW9PD')));
    }
}
