<?php

declare(strict_types=1);

namespace Phil\AgeGate\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeSignal;
use Phil\AgeGate\AssuranceMethod;
use Phil\AgeGate\Exception\InvalidAgeSignal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AgeSignal::class)]
#[CoversClass(InvalidAgeSignal::class)]
#[UsesClass(AgeBracket::class)]
#[UsesClass(AssuranceMethod::class)]
final class AgeSignalTest extends TestCase
{
    public function testTheMomentIsKeptInUtcToTheSecond(): void
    {
        $signal = new AgeSignal(AgeBracket::between(14, 17), AssuranceMethod::SelfDeclaration, new DateTimeImmutable('2026-12-09 13:30:15.987654', new DateTimeZone('America/Toronto')));

        self::assertSame('2026-12-09 18:30:15.000000 +00:00', $signal->observedAt->format('Y-m-d H:i:s.u P'));
        self::assertSame(
            ['bracket' => '14-17', 'method' => 'self-declaration', 'observedAt' => '2026-12-09T18:30:15Z'],
            $signal->toArray(),
        );
    }

    public function testAStoredSignalReadsBackAsItWasWritten(): void
    {
        $data = ['bracket' => '18+', 'method' => 'verification', 'observedAt' => '2028-02-29T00:00:00Z'];
        $signal = AgeSignal::fromArray($data);

        self::assertSame('18+', $signal->bracket->key());
        self::assertSame(AssuranceMethod::Verification, $signal->method);
        self::assertSame($data, $signal->toArray());
    }

    /**
     * @param list<string> $order
     */
    #[TestWith([['bracket', 'method', 'observedAt']])]
    #[TestWith([['bracket', 'observedAt', 'method']])]
    #[TestWith([['method', 'bracket', 'observedAt']])]
    #[TestWith([['method', 'observedAt', 'bracket']])]
    #[TestWith([['observedAt', 'bracket', 'method']])]
    #[TestWith([['observedAt', 'method', 'bracket']])]
    public function testAStoredSignalReadsBackInAnyOrder(array $order): void
    {
        $data = ['bracket' => '14-17', 'method' => 'self-declaration', 'observedAt' => '2026-12-09T18:30:00Z'];

        self::assertSame($data, AgeSignal::fromArray(array_replace(array_flip($order), $data))->toArray());
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function malformed(): iterable
    {
        $keys = 'the keys are bracket, method and observedAt';
        $strings = 'every value is a string';
        $moment = 'the moment is not written 2026-12-09T18:30:00Z';
        $good = ['bracket' => '14-17', 'method' => 'self-declaration', 'observedAt' => '2026-12-09T18:30:00Z'];

        yield 'not an array' => ['14-17', $keys];
        yield 'a list' => [['14-17', 'self-declaration', '2026-12-09T18:30:00Z'], $keys];
        yield 'a key missing' => [['bracket' => '14-17', 'method' => 'self-declaration'], $keys];
        yield 'a key more' => [[...$good, 'birthDate' => '2010-01-01'], $keys];
        yield 'a key in place of another' => [['bracket' => '14-17', 'method' => 'self-declaration', 'seenAt' => '2026-12-09T18:30:00Z'], $keys];
        yield 'a method in place of another' => [['bracket' => '14-17', 'way' => 'self-declaration', 'observedAt' => '2026-12-09T18:30:00Z'], $keys];
        yield 'a bracket in place of another' => [['age' => '14-17', 'method' => 'self-declaration', 'observedAt' => '2026-12-09T18:30:00Z'], $keys];
        yield 'a bracket that is not a string' => [[...$good, 'bracket' => 14], $strings];
        yield 'a method that is not a string' => [[...$good, 'method' => null], $strings];
        yield 'a moment that is not a string' => [[...$good, 'observedAt' => 1765305000], $strings];
        yield 'an unknown method' => [[...$good, 'method' => 'face'], 'the method is unknown'];
        yield 'a moment rolled over' => [[...$good, 'observedAt' => '2026-02-30T00:00:00Z'], $moment];
        yield 'a moment with an offset' => [[...$good, 'observedAt' => '2026-12-09T18:30:00+00:00'], $moment];
        yield 'a moment without its time' => [[...$good, 'observedAt' => '2026-12-09'], $moment];
        yield 'a moment with text after' => [[...$good, 'observedAt' => '2026-12-09T18:30:00Zx'], $moment];
        yield 'a malformed bracket' => [[...$good, 'bracket' => '18'], 'the bracket is not written "14-17" nor "18+"'];
    }

    #[DataProvider('malformed')]
    public function testAMalformedStoredSignalIsRefused(mixed $data, string $why): void
    {
        $this->expectException(InvalidAgeSignal::class);
        $this->expectExceptionMessageIs('The stored age signal is malformed: '.$why.'.');

        AgeSignal::fromArray($data);
    }
}
