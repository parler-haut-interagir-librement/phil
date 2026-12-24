<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application\Sending;

use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Sending\DiscoveredBy;
use Phil\WebmentionBundle\Application\Sending\EndpointDiscovery;
use Phil\WebmentionBundle\Application\Sending\Sender;
use Phil\WebmentionBundle\Application\Sending\SendOutcome;
use Phil\WebmentionBundle\Application\Sending\SendResult;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(Sender::class)]
#[CoversClass(SendResult::class)]
final class SenderTest extends TestCase
{
    /** @var list<array{string, string, string, mixed}> */
    private array $requests = [];

    /**
     * @param callable(string, string): MockResponse $answer
     * @param positive-int                           $maxTargets
     */
    private function sender(callable $answer, int $maxTargets = 50): Sender
    {
        $client = Web::client(function (string $method, string $url, array $options) use ($answer): MockResponse {
            $body = $options['body'] ?? '';
            $this->requests[] = [$method, $url, \is_string($body) ? $body : '', $options['headers'] ?? []];

            return $answer($method, $url);
        });

        return new Sender($client, new EndpointDiscovery($client), $maxTargets);
    }

    private function endpointAt(int $status = 202): callable
    {
        return static fn (string $method): MockResponse => 'GET' === $method
            ? Web::html('', headers: ['Link' => '<https://endpoint.example/wm?site=1>; rel="webmention"'])
            : new MockResponse('Accepted', ['http_code' => $status, 'response_headers' => 302 === $status ? ['Location' => 'https://endpoint.example/elsewhere'] : []]);
    }

    public function testAMentionIsPostedToTheEndpoint(): void
    {
        $result = $this->sender($this->endpointAt())->send(Web::url('https://source.example/notes/1?a=b&c'), Web::url(Web::TARGET));

        self::assertSame(SendOutcome::Accepted, $result->outcome);
        self::assertSame(202, $result->status);
        self::assertSame(Web::TARGET, $result->target->toString());
        self::assertSame('https://endpoint.example/wm?site=1', $result->endpoint?->url->toString());
        self::assertSame(DiscoveredBy::LinkHeader, $result->endpoint->discoveredBy);
        self::assertSame('POST', $this->requests[1][0]);
        self::assertSame('https://endpoint.example/wm?site=1', $this->requests[1][1]);
        self::assertSame('source=https%3A%2F%2Fsource.example%2Fnotes%2F1%3Fa%3Db%26c&target=https%3A%2F%2Fexample.com%2Fpost', $this->requests[1][2]);
        self::assertContains('Content-Type: application/x-www-form-urlencoded', (array) $this->requests[1][3]);
    }

    #[TestWith([200, SendOutcome::Accepted])]
    #[TestWith([201, SendOutcome::Accepted])]
    #[TestWith([299, SendOutcome::Accepted])]
    #[TestWith([400, SendOutcome::Refused])]
    #[TestWith([500, SendOutcome::Refused])]
    #[TestWith([302, SendOutcome::Failed])]
    #[TestWith([303, SendOutcome::Refused])]
    public function testWhatTheEndpointAnswers(int $status, SendOutcome $outcome): void
    {
        $result = $this->sender($this->endpointAt($status))->send(Web::url(Web::SOURCE), Web::url(Web::TARGET));

        self::assertSame($outcome, $result->outcome);
        self::assertSame(SendOutcome::Failed === $outcome ? null : $status, $result->status);
        self::assertNotNull($result->endpoint);
    }

    public function testATargetWithoutEndpoint(): void
    {
        $result = $this->sender(static fn (): MockResponse => Web::html('<p>none</p>'))->send(Web::url(Web::SOURCE), Web::url(Web::TARGET));

        self::assertSame(SendOutcome::NoEndpoint, $result->outcome);
        self::assertNull($result->endpoint);
        self::assertNull($result->status);
        self::assertCount(1, $this->requests);
    }

    public function testTheTargetsOfAContent(): void
    {
        $html = '<p><a href="https://example.com/post#c">a</a> <a href="https://example.com/post">again</a> <a href="/mine">mine</a>'
            .' <a href="https://source.example/other">self</a> <a href="mailto:x@example.com">mail</a> <a href="http://localhost/">local</a>'
            .' <map><area href="https://other.example/"></map> <img src="https://friend.example/i.png"></p>';
        $previous = '<a href="https://friend.example/removed">gone</a><a href="https://other.example/">kept</a>';

        $targets = $this->sender($this->endpointAt())->targets(Web::url(Web::SOURCE), $html, $previous);

        self::assertSame(['https://example.com/post#c', 'https://other.example/', 'https://friend.example/removed'], array_map(static fn (Url $url): string => $url->toString(), $targets));
        self::assertSame([], $this->sender($this->endpointAt())->targets(Web::url(Web::SOURCE), ''));
        self::assertSame(['https://friend.example/removed', 'https://other.example/'], array_map(static fn (Url $url): string => $url->toString(), $this->sender($this->endpointAt())->targets(Web::url(Web::SOURCE), '', $previous)));
    }

    public function testAContentWhoseTreeWouldCostTooMuchNamesNoTarget(): void
    {
        $costly = Web::costlyPage('<a href="https://example.com/1">1</a>');
        $targets = $this->sender($this->endpointAt())->targets(Web::url(Web::SOURCE), $costly, '<a href="https://example.com/2">2</a>');

        self::assertSame(['https://example.com/2'], array_map(static fn (Url $url): string => $url->toString(), $targets));
    }

    public function testTheTargetsStopAtTheCeiling(): void
    {
        $html = '<a href="https://example.com/1">1</a><a href="https://example.com/2">2</a><a href="https://example.com/3">3</a>';

        self::assertSame(['https://example.com/1', 'https://example.com/2'], array_map(static fn (Url $url): string => $url->toString(), $this->sender($this->endpointAt(), 2)->targets(Web::url(Web::SOURCE), $html)));
        self::assertCount(1, $this->sender($this->endpointAt(), 1)->targets(Web::url(Web::SOURCE), $html, $html));
        self::assertCount(3, $this->sender($this->endpointAt(), 3)->targets(Web::url(Web::SOURCE), $html, '<a href="https://example.com/4">4</a>'));
    }

    public function testEveryTargetOfAContentIsTold(): void
    {
        $results = $this->sender($this->endpointAt())->sendFor(Web::url(Web::SOURCE), '<a href="https://example.com/post">a</a>', '<a href="https://other.example/">b</a>');

        self::assertSame([SendOutcome::Accepted, SendOutcome::Accepted], array_map(static fn (SendResult $result): SendOutcome => $result->outcome, $results));
        self::assertSame(['https://example.com/post', 'https://endpoint.example/wm?site=1', 'https://other.example/', 'https://endpoint.example/wm?site=1'], array_column($this->requests, 1));
    }
}
