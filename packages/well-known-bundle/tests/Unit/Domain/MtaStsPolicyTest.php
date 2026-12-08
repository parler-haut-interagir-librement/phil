<?php

declare(strict_types=1);

namespace Phil\WellKnownBundle\Tests\Unit\Domain;

use Phil\WellKnownBundle\Domain\Exception\InvalidValue;
use Phil\WellKnownBundle\Domain\ValueObject\MtaStsPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MtaStsPolicy::class)]
#[CoversClass(InvalidValue::class)]
final class MtaStsPolicyTest extends TestCase
{
    public function testTheExampleOfTheRfc(): void
    {
        $policy = new MtaStsPolicy('enforce', ['mail.example.com', '*.example.net', 'backupmx.example.com'], 604800);

        self::assertSame("version: STSv1\r\nmode: enforce\r\nmx: mail.example.com\r\nmx: *.example.net\r\nmx: backupmx.example.com\r\nmax_age: 604800\r\n", $policy->toString());
        self::assertSame('enforce', $policy->mode);
        self::assertSame(604800, $policy->maxAge);
    }

    public function testThePatternsAreKeptInLowercase(): void
    {
        self::assertSame(['mx1.example.com', '*.example.net'], new MtaStsPolicy(MtaStsPolicy::TESTING, ['MX1.Example.COM', '*.EXAMPLE.net'])->mx);
    }

    public function testAWeekByDefault(): void
    {
        self::assertSame(604800, new MtaStsPolicy(MtaStsPolicy::TESTING, ['mx.example.com'])->maxAge);
    }

    public function testNoneWithdrawsThePolicyWithoutHosts(): void
    {
        self::assertSame("version: STSv1\r\nmode: none\r\nmax_age: 0\r\n", new MtaStsPolicy(MtaStsPolicy::NONE, [], 0)->toString());
    }

    public function testTheLongestLifetime(): void
    {
        self::assertSame(31557600, new MtaStsPolicy(MtaStsPolicy::ENFORCE, ['mx.example.com'], 31557600)->maxAge);
    }

    public function testTheLongestHostName(): void
    {
        $host = implode('.', [str_repeat('a', 63), str_repeat('b', 63), str_repeat('c', 63), str_repeat('d', 61)]);

        self::assertSame([$host], new MtaStsPolicy(MtaStsPolicy::ENFORCE, [$host])->mx);
    }

    /**
     * @return iterable<string, array{string, list<string>, int, string}>
     */
    public static function badPolicies(): iterable
    {
        yield 'an unknown mode' => ['Enforce', ['mx.example.com'], 86400, 'The mode of an MTA-STS policy is enforce, testing or none; "Enforce" is not one.'];
        yield 'a negative lifetime' => ['enforce', ['mx.example.com'], -1, 'The max_age of an MTA-STS policy is from 0 to 31557600 seconds; -1 is not.'];
        yield 'more than a year' => ['enforce', ['mx.example.com'], 31557601, 'from 0 to 31557600 seconds; 31557601 is not.'];
        yield 'enforce without hosts' => ['enforce', [], 86400, 'An MTA-STS policy in enforce mode names at least one MX host.'];
        yield 'testing without hosts' => ['testing', [], 86400, 'An MTA-STS policy in testing mode names at least one MX host.'];
        yield 'a single label' => ['enforce', ['localhost'], 86400, 'An MX pattern of MTA-STS is a host name, such as "mail.example.com" or "*.example.net"; "localhost" is not one.'];
        yield 'a wildcard alone' => ['enforce', ['*'], 86400, 'An MX pattern'];
        yield 'a wildcard over one label' => ['enforce', ['*.com'], 86400, 'An MX pattern'];
        yield 'a wildcard inside' => ['enforce', ['mx.*.example.com'], 86400, 'An MX pattern'];
        yield 'a new line' => ['enforce', ["mx.example.com\nmx: evil.example"], 86400, 'An MX pattern'];
        yield 'a trailing new line' => ['enforce', ["mx.example.com\n"], 86400, 'An MX pattern'];
        yield 'a leading space' => ['enforce', [' mx.example.com'], 86400, 'An MX pattern'];
        yield 'a trailing dot' => ['enforce', ['mx.example.com.'], 86400, 'An MX pattern'];
        yield 'an empty label' => ['enforce', ['mx..example.com'], 86400, 'An MX pattern'];
        yield 'a leading hyphen' => ['enforce', ['-mx.example.com'], 86400, 'An MX pattern'];
        yield 'a trailing hyphen' => ['enforce', ['mx-.example.com'], 86400, 'An MX pattern'];
        yield 'an underscore' => ['enforce', ['mx_1.example.com'], 86400, 'An MX pattern'];
        yield 'a label too long' => ['enforce', [str_repeat('a', 64).'.example.com'], 86400, 'An MX pattern'];
        yield 'a name too long' => ['enforce', [implode('.', [str_repeat('a', 63), str_repeat('b', 63), str_repeat('c', 63), str_repeat('d', 62)])], 86400, 'An MX pattern'];
        yield 'a bad host after a good one' => ['enforce', ['mx.example.com', 'bad host'], 86400, '"bad host" is not one.'];
    }

    /**
     * @param list<string> $mx
     */
    #[DataProvider('badPolicies')]
    public function testABadPolicyIsRefused(string $mode, array $mx, int $maxAge, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        new MtaStsPolicy($mode, $mx, $maxAge);
    }
}
