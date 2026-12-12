<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Infrastructure;

use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\LiveStreamBundle\Infrastructure\Owncast\OwncastStatus;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(OwncastStatus::class)]
final class OwncastStatusTest extends TestCase
{
    public function testTheServerSaysItIsOnTheAir(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['timeout'], $options['max_redirects'], $options['headers']];

            return new MockResponse('{"online":true,"viewerCount":12}');
        });

        self::assertTrue(new OwncastStatus($client, 2.5)->isLive(Channel::owncast(Url::fromString('https://live.example.com/club'))));
        self::assertSame('GET', $requests[0][0]);
        self::assertSame('https://live.example.com/club/api/status', $requests[0][1]);
        self::assertSame(2.5, $requests[0][2]);
        self::assertSame(0, $requests[0][3]);
        self::assertIsArray($requests[0][4]);
        self::assertContains('Accept: application/json', $requests[0][4]);
    }

    public function testFiveSecondsByDefault(): void
    {
        $timeout = null;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$timeout): MockResponse {
            $timeout = $options['timeout'];

            return new MockResponse('{"online":false}');
        });

        self::assertFalse(new OwncastStatus($client)->isLive($this->channel()));
        self::assertSame(5.0, $timeout);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function unclearAnswers(): iterable
    {
        yield 'an error' => [new MockResponse('{"online":true}', ['http_code' => 503])];
        yield 'a redirection' => [new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://elsewhere.example.com/']])];
        yield 'no field' => [new MockResponse('{}')];
        yield 'a string' => [new MockResponse('{"online":"yes"}')];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'a failed connection' => [new MockResponse([new TransportException('refused')])];
    }

    #[DataProvider('unclearAnswers')]
    public function testAnUnclearAnswerSaysNothing(MockResponse $response): void
    {
        self::assertNull(new OwncastStatus(new MockHttpClient($response))->isLive($this->channel()));
    }

    public function testAnotherPlatformIsNotAsked(): void
    {
        $client = new MockHttpClient();

        self::assertNull(new OwncastStatus($client)->isLive(Channel::twitch('gnome')));
        self::assertSame(0, $client->getRequestsCount());
    }

    private function channel(): Channel
    {
        return Channel::owncast(Url::fromString('https://live.example.com'));
    }
}
