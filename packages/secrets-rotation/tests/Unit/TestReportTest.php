<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use Phil\SecretsRotation\TestReport;
use Phil\SecretsRotation\TestResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TestReport::class)]
#[CoversClass(TestResult::class)]
final class TestReportTest extends TestCase
{
    public function testAReportWithoutTesterPasses(): void
    {
        $report = new TestReport('app', 2, []);

        self::assertTrue($report->passed());
        self::assertSame([], $report->failures());
        self::assertSame('', $report->summary());
        self::assertSame('app', $report->secret);
        self::assertSame(2, $report->version);
    }

    public function testOneRefusalFailsTheReport(): void
    {
        $passed = TestResult::passed('signer');
        $refused = TestResult::failed('messenger', 'the consumer rejected the signature');
        $other = TestResult::failed('provider', 'unauthorized');
        $report = new TestReport('app', 2, [$passed, $refused, $other]);

        self::assertTrue($passed->passed);
        self::assertNull($passed->reason);
        self::assertSame('signer', $passed->tester);
        self::assertFalse($refused->passed);
        self::assertSame('the consumer rejected the signature', $refused->reason);
        self::assertFalse($report->passed());
        self::assertSame([$refused, $other], $report->failures());
        self::assertSame('messenger: the consumer rejected the signature; provider: unauthorized', $report->summary());
    }
}
