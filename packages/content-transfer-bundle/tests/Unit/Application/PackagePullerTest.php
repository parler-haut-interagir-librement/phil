<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit\Application;

use Override;
use Phil\ContentTransfer\Exception\InvalidPackage;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Application\Exception\ForeignPackage;
use Phil\ContentTransferBundle\Application\Exception\PullFailed;
use Phil\ContentTransferBundle\Application\InMemoryReceiptStore;
use Phil\ContentTransferBundle\Application\PackagePuller;
use Phil\ContentTransferBundle\Application\PackageSource;
use Phil\ContentTransferBundle\Tests\Fixture\MemorySite;
use Phil\ContentTransferBundle\Tests\Fixture\Packages;
use Phil\SafeHttp\Exception\RefusedAddress;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(PackagePuller::class)]
#[CoversClass(PackageSource::class)]
#[CoversClass(PullFailed::class)]
final class PackagePullerTest extends TestCase
{
    private const array RESOLVE = ['site-a.example' => '93.184.215.14', 'internal.example' => '10.0.0.8'];

    private const string TOKEN = 'a-token-of-the-target-site-of-at-least-32-bytes';

    private InMemoryReceiptStore $receipts;

    #[Override]
    protected function setUp(): void
    {
        $this->receipts = new InMemoryReceiptStore();
    }

    /** @var list<array{method: string, url: string, headers: list<string>}> */
    private array $requests = [];

    public function testThePackageOfTheRootsIsPulledWithTheTokenAndKept(): void
    {
        $json = Packages::json();
        $receipt = $this->puller([new MockResponse($json, ['response_headers' => ['Content-Type' => 'application/json; charset=utf-8']])])
            ->pull('site-a', [new ItemRef('page', '42'), new ItemRef('page', 'é 1')], 2);

        self::assertSame('GET', $this->requests[0]['method']);
        self::assertSame('https://site-a.example/content-transfer/export?root%5B0%5D=page%3A42&root%5B1%5D=page%3A%C3%A9%201&depth=2', $this->requests[0]['url']);
        self::assertContains('Authorization: Bearer '.self::TOKEN, $this->requests[0]['headers']);
        self::assertContains('Accept: application/json', $this->requests[0]['headers']);
        self::assertSame('site-a', $receipt->source);
        self::assertSame('site-a.example', $receipt->origin);
        self::assertSame($json, $this->receipts->package($receipt->id));
    }

    public function testAnExportAddressWithAQueryKeepsIt(): void
    {
        $this->puller([new MockResponse(Packages::json(), ['response_headers' => ['Content-Type' => 'application/json']])], 'https://site-a.example/export?site=main')
            ->pull('site-a', [new ItemRef('page', '42')]);

        self::assertSame('https://site-a.example/export?site=main&root%5B0%5D=page%3A42&depth=3', $this->requests[0]['url']);
    }

    public function testAnUnknownSourceIsRefusedBeforeAnyRequest(): void
    {
        $puller = $this->puller([]);

        try {
            $puller->pull('site-b', [new ItemRef('page', '42')]);
            self::fail('An unknown source was pulled.');
        } catch (PullFailed $pullFailed) {
            self::assertSame('No source site is configured under the name "site-b".', $pullFailed->getMessage());
        }

        self::assertSame([], $this->requests);
        self::assertSame(['site-a'], $puller->sources());
    }

    public function testAnAnswerOtherThanOkIsRefused(): void
    {
        $this->expectExceptionObject(PullFailed::status('site-a', 401));

        $this->puller([new MockResponse('', ['http_code' => 401, 'response_headers' => ['Content-Type' => 'application/json']])])->pull('site-a', [new ItemRef('page', '42')]);
    }

    public function testAnAnswerThatIsNotJsonIsRefused(): void
    {
        try {
            $this->puller([new MockResponse('<html></html>', ['response_headers' => ['Content-Type' => 'text/html']])])->pull('site-a', [new ItemRef('page', '42')]);
            self::fail('An HTML page was received.');
        } catch (PullFailed $pullFailed) {
            self::assertSame('The source site "site-a" answered with "text/html", not "application/json".', $pullFailed->getMessage());
        }

        self::assertSame([], $this->receipts->recent(1));
        self::assertSame('The source site "site-a" answered with "no media type", not "application/json".', PullFailed::notJson('site-a', null)->getMessage());
    }

    public function testAPackageLargerThanTheClientReadsIsRefused(): void
    {
        $this->expectExceptionObject(PullFailed::truncated('site-a'));

        $this->puller([new MockResponse(Packages::json().str_repeat(' ', 2048), ['response_headers' => ['Content-Type' => 'application/json']])], limits: new Limits(maxBytes: 1024))->pull('site-a', [new ItemRef('page', '42')]);
    }

    public function testASourceOnAPrivateNetworkIsUnreachable(): void
    {
        try {
            $this->puller([], 'https://internal.example/export')->pull('site-a', [new ItemRef('page', '42')]);
            self::fail('A private address was requested.');
        } catch (PullFailed $pullFailed) {
            self::assertInstanceOf(RefusedAddress::class, $pullFailed->getPrevious());
            self::assertStringStartsWith('The source site "site-a" could not be reached: ', $pullFailed->getMessage());
        }
    }

    public function testATokenIsNeverSentOverHttpToAPublicHost(): void
    {
        try {
            $this->puller([], 'http://site-a.example/export', allowLocalhost: true)->pull('site-a', [new ItemRef('page', '42')]);
            self::fail('The token was sent in clear.');
        } catch (PullFailed $pullFailed) {
            self::assertSame('The export of the source site "site-a" is not on HTTPS: its token is not sent in clear.', $pullFailed->getMessage());
        }

        self::assertSame([], $this->requests);
    }

    /**
     * @return iterable<string, array{mixed, bool, bool}>
     */
    public static function exports(): iterable
    {
        yield 'https' => ['https://site-a.example/export', false, true];
        yield 'http' => ['http://site-a.example/export', false, false];
        yield 'http with leave for localhost' => ['http://site-a.example/export', true, false];
        yield 'http on localhost' => ['http://localhost:8000/export', true, true];
        yield 'http under .localhost' => ['http://site-a.localhost/export', true, true];
        yield 'http on localhost without leave' => ['http://localhost:8000/export', false, false];
        yield 'https with a fragment' => ['https://site-a.example/export#top', false, false];
        yield 'not an address' => ['/export', false, false];
        yield 'not text' => [42, false, false];
    }

    #[DataProvider('exports')]
    public function testTheTokenTravelsOverHttpsOrToALoopbackName(mixed $url, bool $allowLocalhost, bool $safe): void
    {
        self::assertSame($safe, PackageSource::carriesTokenSafely($url, $allowLocalhost));
    }

    public function testAPackageOfAnotherSiteIsRefused(): void
    {
        $this->expectException(ForeignPackage::class);

        $this->puller([new MockResponse(Packages::json('site-c.example'), ['response_headers' => ['Content-Type' => 'application/json']])])->pull('site-a', [new ItemRef('page', '42')]);
    }

    public function testABrokenPackageIsRefused(): void
    {
        $this->expectException(InvalidPackage::class);

        $this->puller([new MockResponse('{}', ['response_headers' => ['Content-Type' => 'application/json']])])->pull('site-a', [new ItemRef('page', '42')]);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function puller(array $responses, string $url = 'https://site-a.example/content-transfer/export', Limits $limits = new Limits(), bool $allowLocalhost = false): PackagePuller
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            /** @var list<string> $headers */
            $headers = $options['headers'] ?? [];
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers];

            return array_shift($responses) ?? new MockResponse('', ['http_code' => 500]);
        });
        $transfers = new ContentTransfers($this->receipts, new MemorySite(), new InMemoryIdentityMap(), new MockClock(), Rules::defaults(), true);

        return new PackagePuller([new PackageSource('site-a', $url, 'site-a.example', self::TOKEN, $allowLocalhost)], $transfers, new SafeHttpClient($client, $limits, self::RESOLVE));
    }
}
