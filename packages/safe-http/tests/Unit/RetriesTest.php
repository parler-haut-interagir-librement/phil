<?php

declare(strict_types=1);

namespace Phil\SafeHttp\Tests\Unit;

use DateTimeImmutable;
use Phil\SafeHttp\Exception\InvalidLimits;
use Phil\SafeHttp\Retries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Retries::class)]
final class RetriesTest extends TestCase
{
    public function testNoRetryByDefault(): void
    {
        $retries = new Retries();

        self::assertSame([0, 0.2, 2.0], [$retries->max, $retries->baseDelay, $retries->maxDelay]);
        self::assertFalse($retries->allows('GET', []));
    }

    /**
     * @return iterable<string, array{string, array<string, string>, bool}>
     */
    public static function requests(): iterable
    {
        yield 'GET' => ['GET', [], true];
        yield 'HEAD' => ['HEAD', [], true];
        yield 'PUT' => ['PUT', [], true];
        yield 'DELETE' => ['DELETE', [], true];
        yield 'POST' => ['POST', [], false];
        yield 'PATCH' => ['PATCH', [], false];
        yield 'OPTIONS' => ['OPTIONS', [], true];
        yield 'TRACE' => ['TRACE', [], false];
        yield 'POST with an Idempotency-Key' => ['POST', ['Content-Type' => 'application/json', 'Idempotency-Key' => 'k-1'], true];
        yield 'PATCH with an idempotency-key in lower case' => ['PATCH', ['idempotency-key' => 'k-1'], true];
        yield 'POST with another key' => ['POST', ['X-Idempotency' => 'k-1'], false];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('requests')]
    public function testOnlyARequestThatSendsNothingTwiceIsRetried(string $method, array $headers, bool $allowed): void
    {
        self::assertSame($allowed, new Retries(1)->allows($method, $headers));
    }

    public function testTheRetriedStatuses(): void
    {
        $retries = new Retries(2);
        $retried = array_values(array_filter(range(100, 599), $retries->retriesStatus(...)));

        self::assertSame([429, 502, 503, 504], $retried);
    }

    public function testTheBackoffDoublesUpToItsLongestDelay(): void
    {
        $retries = new Retries(2, 0.5, 1.5);

        self::assertSame([0.5, 1.0, 1.5, 1.5], [$retries->delay(0, 1.0), $retries->delay(1, 1.0), $retries->delay(2, 1.0), $retries->delay(5, 1.0)]);
        self::assertSame([0.0, 0.25, 0.5], [$retries->delay(0, 0.0), $retries->delay(0, 0.5), $retries->delay(1, 0.5)]);
    }

    public function testARetryAfterInSecondsReplacesTheBackoffOfA429OrA503(): void
    {
        $retries = new Retries(2);

        self::assertSame([7.0, 7.0, 0.0], [$retries->delay(0, 0.5, 429, '7'), $retries->delay(1, 0.5, 503, ' 7 '), $retries->delay(0, 0.5, 503, '0')]);
    }

    public function testARetryAfterOfAnotherStatusIsIgnored(): void
    {
        $retries = new Retries(2);

        self::assertSame([0.1, 0.1, 0.2], [$retries->delay(0, 0.5, 502, '7'), $retries->delay(0, 0.5, 504, '7'), $retries->delay(1, 0.5, null, '7')]);
    }

    public function testARetryAfterDateIsCountedFromNow(): void
    {
        $retries = new Retries(2);
        $now = new DateTimeImmutable('2026-12-10 12:00:00 UTC');

        self::assertSame(4.0, $retries->delay(0, 0.5, 503, 'Thu, 10 Dec 2026 12:00:04 GMT', $now));
        self::assertSame(0.0, $retries->delay(0, 0.5, 429, 'Thu, 10 Dec 2026 11:59:00 GMT', $now));
        self::assertSame(4.0, $retries->delay(0, 0.5, 503, " \tThu, 10 Dec 2026 12:00:04 GMT\t ", $now), 'white space around');
    }

    /**
     * @return iterable<string, array{string, DateTimeImmutable|null}>
     */
    public static function unreadable(): iterable
    {
        $now = new DateTimeImmutable('2026-12-10 12:00:00 UTC');

        yield 'negative' => ['-3', $now];
        yield 'seconds on two lines' => ["7\n", $now];
        yield 'a date on two lines' => ["Thu, 10 Dec 2026 12:00:04 GMT\n", $now];
        yield 'fraction' => ['1.5', $now];
        yield 'too many digits' => ['1234567890', $now];
        yield 'a word' => ['soon', $now];
        yield 'a date with more after it' => ['Thu, 10 Dec 2026 12:00:04 GMT later', $now];
        yield 'a date without a clock' => ['Thu, 10 Dec 2026 12:00:04 GMT', null];
        yield 'a date with a NUL byte' => ["Thu, 10 Dec\0 2026 12:00:04 GMT", $now];
        yield 'NUL bytes' => ["T ,\0\0\0\0", $now];
        yield 'an obsolete date' => ['Thursday, 10-Dec-26 12:00:04 GMT', $now];
        yield 'a date in another zone' => ['Thu, 10 Dec 2026 12:00:04 UTC', $now];
        yield 'a month that is no month' => ['Thu, 10 Xyz 2026 12:00:04 GMT', $now];
    }

    #[DataProvider('unreadable')]
    public function testAnUnreadableRetryAfterFallsBackToTheBackoff(string $value, ?DateTimeImmutable $now): void
    {
        self::assertSame(0.1, new Retries(2)->delay(0, 0.5, 503, $value, $now));
    }

    /**
     * @return iterable<string, array{int, float, float, string}>
     */
    public static function outOfBounds(): iterable
    {
        yield 'negative retries' => [-1, 0.2, 2.0, 'The retries is -1; it must lie between 0 and 2.'];
        yield 'three retries' => [3, 0.2, 2.0, 'The retries is 3; it must lie between 0 and 2.'];
        yield 'a base delay too short' => [1, 0.0009, 2.0, 'The base delay of the retries is 0.0009; it must lie between 0.001 and 30.'];
        yield 'a base delay too long' => [1, 30.5, 31.0, 'The base delay of the retries is 30.5; it must lie between 0.001 and 30.'];
        yield 'a longest delay below the base' => [1, 1.0, 0.5, 'The longest delay of the retries is 0.5; it must lie between 1 and 30.'];
        yield 'a longest delay too long' => [1, 1.0, 30.5, 'The longest delay of the retries is 30.5; it must lie between 1 and 30.'];
    }

    #[DataProvider('outOfBounds')]
    public function testBoundsAreChecked(int $max, float $baseDelay, float $maxDelay, string $message): void
    {
        $this->expectException(InvalidLimits::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Retries($max, $baseDelay, $maxDelay);
    }

    public function testTheBoundsThemselvesAreAccepted(): void
    {
        $retries = new Retries(2, 0.001, 30.0);
        $same = new Retries(0, 30.0, 30.0);

        self::assertSame([2, 0.001, 30.0, 0, 30.0], [$retries->max, $retries->baseDelay, $retries->maxDelay, $same->max, $same->baseDelay]);
    }
}
