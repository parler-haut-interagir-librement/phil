<?php

declare(strict_types=1);

namespace Phil\ErrorTracking\Tests\Unit;

use Phil\ErrorTracking\RequestSummary;
use Phil\IpAnonymizer\Truncation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequestSummary::class)]
final class RequestSummaryTest extends TestCase
{
    public function testASummaryIsBounded(): void
    {
        $headers = [];

        for ($index = 0; $index < 60; ++$index) {
            $headers['X-Header-'.$index] = str_repeat('v', 2000);
        }

        $summary = new RequestSummary(str_repeat('get', 10), str_repeat('u', 3000), str_repeat('r', 300), $headers, str_repeat('1', 100), array_keys($headers));

        self::assertSame('GETGETGETGETGETG', $summary->method);
        self::assertSame(str_repeat('u', RequestSummary::MAX_URL_LENGTH), $summary->url);
        self::assertSame(str_repeat('r', 255), $summary->route);
        self::assertSame(str_repeat('1', 64), $summary->clientAddress);
        self::assertCount(RequestSummary::MAX_HEADERS, $summary->headers);
        self::assertSame(str_repeat('v', RequestSummary::MAX_HEADER_LENGTH), $summary->headers['x-header-49']);
        self::assertArrayNotHasKey('x-header-50', $summary->headers);
        self::assertSame([2048, 50, 1024], [RequestSummary::MAX_URL_LENGTH, RequestSummary::MAX_HEADERS, RequestSummary::MAX_HEADER_LENGTH]);
    }

    public function testTheDefaults(): void
    {
        $summary = new RequestSummary('post', '/orders');

        self::assertSame('POST', $summary->method);
        self::assertSame('/orders', $summary->url);
        self::assertNull($summary->route);
        self::assertSame([], $summary->headers);
        self::assertNull($summary->clientAddress);
        self::assertSame([], $summary->extraHeaders);
    }

    public function testOnlyTheDefaultAndTheNamedHeadersAreKept(): void
    {
        $headers = ['User-Agent' => 'Firefox/140', 'X-Request-Id' => 'r1', 'Cf-Access-Jwt-Assertion' => 'eyJ.a.b', 'X-Access-Key' => 'k', 'HX-Current-URL' => 'https://example.com/invitation/SECRET'];

        self::assertSame(['user-agent' => 'Firefox/140'], new RequestSummary('GET', '/', headers: $headers)->headers);

        $named = RequestSummary::anonymized('GET', '/', null, $headers, null, new Truncation(), ['X-Request-ID', 'X-Absent', 'user-agent']);
        self::assertSame(['user-agent' => 'Firefox/140', 'x-request-id' => 'r1'], $named->headers);
        self::assertSame(['x-request-id'], $named->extraHeaders);

        $defaults = array_fill_keys(['accept', 'accept-language', 'content-length', 'content-type', 'host', 'origin', 'referer', 'user-agent', 'x-requested-with'], 'v');
        self::assertSame($defaults, new RequestSummary('GET', '/', headers: $defaults)->headers);
    }

    public function testAHeaderIsKeptWhateverComesBeforeIt(): void
    {
        $headers = array_fill_keys(array_map(static fn (int $index): string => 'x-junk-'.$index, range(1, 60)), 'v');

        self::assertSame(['accept' => 'text/html'], new RequestSummary('GET', '/', headers: $headers + ['Accept' => 'text/html'])->headers);
    }

    public function testTheClientAddressIsAnonymized(): void
    {
        $summary = RequestSummary::anonymized('GET', '/a', 'home', ['Accept' => 'text/html'], '192.0.2.123', new Truncation());

        self::assertSame('192.0.2.0', $summary->clientAddress);
        self::assertSame('home', $summary->route);
        self::assertSame(['accept' => 'text/html'], $summary->headers);
        self::assertSame('GET', $summary->method);
        self::assertSame('/a', $summary->url);
        self::assertNull(RequestSummary::anonymized('GET', '/a', null, [], 'not an address', new Truncation())->clientAddress);
        self::assertNull(RequestSummary::anonymized('GET', '/a', null, [], null, new Truncation())->clientAddress);
    }

    public function testTheHeadersThatCarryTheClientsAddressAreDropped(): void
    {
        $headers = ['Accept' => 'text/html'];

        foreach (RequestSummary::CLIENT_ADDRESS_HEADERS as $name) {
            $headers[strtoupper($name)] = '203.0.113.9';
        }

        $headers['X-Forwarded-Proto'] = 'https';
        $summary = RequestSummary::anonymized('GET', '/a', null, $headers, '203.0.113.9', new Truncation(), array_keys($headers));

        self::assertSame(['accept' => 'text/html', 'x-forwarded-proto' => 'https'], $summary->headers);
        self::assertSame('203.0.113.0', $summary->clientAddress);

        foreach (['x-forwarded-for', 'forwarded', 'x-real-ip', 'cf-connecting-ip', 'true-client-ip', 'x-client-ip', 'fly-client-ip', 'x-azure-clientip', 'x-azure-socketip', 'do-connecting-ip', 'x-vercel-forwarded-for'] as $name) {
            self::assertContains($name, RequestSummary::CLIENT_ADDRESS_HEADERS);
        }
    }
}
