<?php

declare(strict_types=1);

namespace Phil\Indexnow\Tests\Unit;

use Phil\Indexnow\Outcome;
use Phil\Indexnow\SubmissionResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Outcome::class)]
#[CoversClass(SubmissionResult::class)]
final class OutcomeTest extends TestCase
{
    /**
     * @return iterable<string, array{int, Outcome, bool, bool}>
     */
    public static function statuses(): iterable
    {
        yield '200' => [200, Outcome::Accepted, true, false];
        yield '202' => [202, Outcome::KeyPending, true, false];
        yield '400' => [400, Outcome::BadRequest, false, false];
        yield '403' => [403, Outcome::KeyInvalid, false, false];
        yield '422' => [422, Outcome::UrlsRefused, false, false];
        yield '429' => [429, Outcome::Throttled, false, true];
        yield '500' => [500, Outcome::Failed, false, true];
        yield '204' => [204, Outcome::Failed, false, true];
        yield '301' => [301, Outcome::Failed, false, true];
    }

    #[DataProvider('statuses')]
    public function testAStatusReadsAsTheProtocolDefinesIt(int $status, Outcome $outcome, bool $taken, bool $retryable): void
    {
        self::assertSame($outcome, Outcome::fromStatus($status));
        self::assertSame($taken, $outcome->isTaken());
        self::assertSame($retryable, $outcome->isRetryable());
    }

    public function testAnUnreachableEndpointIsRetriedAndTookNothing(): void
    {
        self::assertTrue(Outcome::Unreachable->isRetryable());
        self::assertFalse(Outcome::Unreachable->isTaken());
    }

    public function testAResultKeepsItsHostCountOutcomeAndStatus(): void
    {
        $result = new SubmissionResult('example.org', 3, Outcome::Accepted, 200);

        self::assertSame('example.org', $result->host);
        self::assertSame(3, $result->urlCount);
        self::assertSame(Outcome::Accepted, $result->outcome);
        self::assertSame(200, $result->status);
        self::assertNull(new SubmissionResult('example.org', 3, Outcome::Unreachable)->status);
    }
}
