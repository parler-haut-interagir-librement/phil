<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\IndexnowBundle\Infrastructure\Event\FlushIndexNow;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(FlushIndexNow::class)]
final class FlushIndexNowTest extends TestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-23 10:00:00 UTC'));
    }

    public function testItSubmitsTheQueueOnlyWhenItHoldsAnAddress(): void
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 200]));
        $indexNow = $this->indexNow($client);
        $flush = new FlushIndexNow(static fn (): IndexNow => $indexNow, $this->clock);

        $flush();
        self::assertSame(0, $client->getRequestsCount());

        $indexNow->queueUrl(Url::fromString('https://example.org/news/1'));
        $flush();

        self::assertSame(1, $client->getRequestsCount());
        self::assertSame(0, $indexNow->pending());
    }

    /**
     * The service is asked for at each event: a worker that published nothing at first still submits later.
     */
    public function testItWaitsForSomethingToHaveUsedTheService(): void
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 200]));
        $used = null;
        $flush = new FlushIndexNow(static function () use (&$used): ?IndexNow {
            return $used;
        }, $this->clock);
        $flush();

        $used = $this->indexNow($client);
        $used->queueUrl(Url::fromString('https://example.org/news/1'));
        $flush();

        self::assertSame(1, $client->getRequestsCount());
    }

    public function testAnEndpointThatTakesNothingForNowIsAskedAgainLaterAndLater(): void
    {
        $status = 429;
        $client = new MockHttpClient(static function () use (&$status): MockResponse {
            return new MockResponse('', ['http_code' => $status]);
        });
        $indexNow = $this->indexNow($client);
        $flush = new FlushIndexNow(static fn (): IndexNow => $indexNow, $this->clock);
        $indexNow->queueUrl(Url::fromString('https://example.org/news/1'));

        $flush();
        self::assertSame(1, $client->getRequestsCount());

        foreach ([60, 120, 240, 480, 960, 1920, 3600, 3600] as $index => $wait) {
            $this->clock->sleep($wait - 1);
            $flush();
            self::assertSame($index + 1, $client->getRequestsCount(), $wait.' s: too soon');

            $this->clock->sleep(1);
            $flush();
            self::assertSame($index + 2, $client->getRequestsCount(), $wait.' s');
        }

        $status = 200;
        $this->clock->sleep(3600);
        $flush();
        self::assertSame(0, $indexNow->pending());

        $status = 429;
        $indexNow->queueUrl(Url::fromString('https://example.org/news/2'));
        $flush();
        self::assertSame(11, $client->getRequestsCount(), 'A success ends the wait.');
        $this->clock->sleep(60);
        $flush();
        self::assertSame(12, $client->getRequestsCount(), 'The wait starts over at a minute.');
    }

    public function testWhatGoesWrongIsLoggedAndFailsNothing(): void
    {
        $failure = new RuntimeException('no key');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('error')->with('The IndexNow queue could not be submitted: {error}', ['error' => 'no key', 'exception' => $failure]);
        $flush = new FlushIndexNow(static fn (): IndexNow => throw $failure, $this->clock, $logger);

        $flush();
        $flush();
        $this->clock->sleep(60);
        $flush();
    }

    public function testWithoutALogTheFailureIsStillHeld(): void
    {
        $this->expectNotToPerformAssertions();

        new FlushIndexNow(static fn (): IndexNow => throw new RuntimeException('no key'), $this->clock)();
    }

    private function indexNow(MockHttpClient $client): IndexNow
    {
        return new IndexNow([new Site('example.org', new Key('0123456789abcdef'))], new HttpSubmissionSender($client));
    }
}
