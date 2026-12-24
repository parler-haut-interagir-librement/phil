<?php

declare(strict_types=1);

namespace Phil\Indexnow\Tests\Unit;

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\Key;
use Phil\Indexnow\Outcome;
use Phil\Indexnow\Site;
use Phil\Indexnow\Submission;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(HttpSubmissionSender::class)]
final class HttpSubmissionSenderTest extends TestCase
{
    private Submission $submission;

    protected function setUp(): void
    {
        $this->submission = new Submission(new Site('example.org', new Key('abcdefgh')), [
            Url::fromString('https://example.org/fr/été'),
            Url::fromString('https://example.org/b'),
        ]);
    }

    public function testTheSubmissionIsPostedAsJsonInUtf8ToTheSharedEndpoint(): void
    {
        $response = new MockResponse('', ['http_code' => 200]);
        $client = new MockHttpClient($response);

        $result = new HttpSubmissionSender($client)->send($this->submission);

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.indexnow.org/indexnow', $response->getRequestUrl());
        $headers = $response->getRequestOptions()['headers'];
        self::assertIsArray($headers);
        self::assertContains('Content-Type: application/json; charset=utf-8', $headers);
        self::assertSame('{"host":"example.org","key":"abcdefgh","urlList":["https://example.org/fr/%C3%A9t%C3%A9","https://example.org/b"]}', $response->getRequestOptions()['body']);
        self::assertSame(0, $response->getRequestOptions()['max_redirects']);
        self::assertSame(10.0, $response->getRequestOptions()['timeout']);
        self::assertSame('example.org', $result->host);
        self::assertSame(2, $result->urlCount);
        self::assertSame(Outcome::Accepted, $result->outcome);
        self::assertSame(200, $result->status);
    }

    public function testAnEngineOfItsOwnAndAnotherWaitAreTaken(): void
    {
        $response = new MockResponse('', ['http_code' => 202]);

        $result = new HttpSubmissionSender(new MockHttpClient($response), 'https://www.bing.com/indexnow', 2.5)->send($this->submission);

        self::assertSame('https://www.bing.com/indexnow', $response->getRequestUrl());
        self::assertSame(2.5, $response->getRequestOptions()['timeout']);
        self::assertSame(Outcome::KeyPending, $result->outcome);
    }

    public function testARefusalIsAnOutcomeWithItsStatus(): void
    {
        $result = new HttpSubmissionSender(new MockHttpClient(new MockResponse('', ['http_code' => 422])))->send($this->submission);

        self::assertSame(Outcome::UrlsRefused, $result->outcome);
        self::assertSame(422, $result->status);
    }

    public function testAnUnreachableEndpointIsAnOutcomeWithoutStatus(): void
    {
        $result = new HttpSubmissionSender(new MockHttpClient(new MockResponse('', ['error' => 'Could not resolve host'])))->send($this->submission);

        self::assertSame(Outcome::Unreachable, $result->outcome);
        self::assertNull($result->status);
        self::assertSame(2, $result->urlCount);
        self::assertSame('example.org', $result->host);
    }

    public function testAnEndpointOverPlainHttpIsRefused(): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('An IndexNow endpoint is an https address; "http://api.indexnow.org/indexnow" is not.');

        new HttpSubmissionSender(new MockHttpClient(), 'http://api.indexnow.org/indexnow');
    }

    public function testAWaitThatIsNotPositiveIsRefused(): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('The wait for an IndexNow endpoint is positive.');

        new HttpSubmissionSender(new MockHttpClient(), timeout: 0.0);
    }

    public function testTheEndpointIsNormalised(): void
    {
        $response = new MockResponse('', ['http_code' => 200]);

        new HttpSubmissionSender(new MockHttpClient($response), 'https://API.indexnow.org:443/indexnow')->send($this->submission);

        self::assertSame('https://api.indexnow.org/indexnow', $response->getRequestUrl());
    }
}
