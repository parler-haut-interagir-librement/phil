<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Domain;

use Phil\McpBundle\Domain\Exposure;
use Phil\McpBundle\Domain\SessionExposures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SessionExposures::class)]
final class SessionExposuresTest extends TestCase
{
    public function testNone(): void
    {
        $none = SessionExposures::none();

        self::assertSame([], $none->toStored());
        self::assertFalse($none->isLethal());
        self::assertTrue($none->remembered);
        self::assertTrue(SessionExposures::fromStored(['private_data'])->remembered);
    }

    public function testWithoutMemoryStaysSoWhateverIsAdded(): void
    {
        $possible = SessionExposures::withoutMemory([Exposure::PrivateData])->with([Exposure::OutsideText]);

        self::assertFalse($possible->remembered);
        self::assertSame(['private_data', 'outside_text'], $possible->toStored());
    }

    public function testExposuresAddUpOnceEachInTheirOrder(): void
    {
        $session = SessionExposures::none()->with([Exposure::Exfiltration])->with([Exposure::PrivateData, Exposure::Exfiltration]);

        self::assertSame(['private_data', 'exfiltration'], $session->toStored());
        self::assertTrue($session->has(Exposure::PrivateData));
        self::assertFalse($session->has(Exposure::OutsideText));
        self::assertFalse($session->isLethal());
    }

    public function testAddingLeavesTheSessionAsItWas(): void
    {
        $session = SessionExposures::none();
        $session->with([Exposure::OutsideText]);

        self::assertSame([], $session->toStored());
    }

    public function testTheThreeTogetherAreLethal(): void
    {
        self::assertTrue(SessionExposures::none()->with(Exposure::cases())->isLethal());
    }

    /**
     * @return iterable<string, array{mixed, list<string>}>
     */
    public static function stored(): iterable
    {
        yield 'nothing' => [null, []];
        yield 'a string' => ['private_data', []];
        yield 'what was stored' => [['outside_text', 'private_data'], ['private_data', 'outside_text']];
        yield 'unknown values and other types left out' => [['private_data', 'shell', 3, ['exfiltration'], 'private_data'], ['private_data']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('stored')]
    public function testReadingWhatASessionStored(mixed $stored, array $expected): void
    {
        self::assertSame($expected, SessionExposures::fromStored($stored)->toStored());
    }
}
