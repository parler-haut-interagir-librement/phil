<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure;

use Phil\WebmentionBundle\Application\HostTargetPolicy;
use Phil\WebmentionBundle\Application\Receiver;
use Phil\WebmentionBundle\Infrastructure\Http\ReceiveController;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(ReceiveController::class)]
final class ReceiveControllerTest extends TestCase
{
    private InMemoryMentionStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
    }

    /**
     * @param positive-int $maxDue
     */
    private function post(string $body, string $type = 'application/x-www-form-urlencoded', int $maxDue = 10): Response
    {
        $controller = new ReceiveController(new Receiver($this->store, new HostTargetPolicy(['example.com']), new MockClock(Web::at()), $maxDue));

        return $controller(Request::create('https://example.com/webmention', 'POST', [], [], [], ['CONTENT_TYPE' => $type], $body));
    }

    private function assertAnswer(Response $response, int $status, string $text): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame($text."\n", $response->getContent());
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testAMentionIsAccepted(): void
    {
        $response = $this->post('source='.rawurlencode(Web::SOURCE).'&target='.rawurlencode(Web::TARGET));

        $this->assertAnswer($response, 202, 'Accepted: the mention will be verified.');
        self::assertSame(1, $this->store->countDue());
        self::assertNull($response->headers->get('Retry-After'));
    }

    public function testACharsetIsAllowed(): void
    {
        self::assertSame(202, $this->post('source='.rawurlencode(Web::SOURCE).'&target='.rawurlencode(Web::TARGET), 'application/x-www-form-urlencoded; charset=UTF-8')->getStatusCode());
    }

    #[TestWith(['target=https%3A%2F%2Fexample.com%2Fpost', 'The parameter "source" is missing.'])]
    #[TestWith(['source[]=a&target=https%3A%2F%2Fexample.com%2Fpost', 'The parameter "source" is missing.'])]
    #[TestWith(['source=https%3A%2F%2Fsource.example%2F', 'The parameter "target" is missing.'])]
    #[TestWith(['source=https%3A%2F%2Fsource.example%2F&target=https%3A%2F%2Fother.example%2F', 'The target is not a page of this site that accepts mentions.'])]
    public function testAWrongMentionIsRefused(string $body, string $reason): void
    {
        $response = $this->post($body);

        $this->assertAnswer($response, 400, $reason);
        self::assertNull($response->headers->get('Retry-After'));
    }

    public function testAFullQueueAsksToComeBack(): void
    {
        $this->post('source='.rawurlencode(Web::SOURCE).'&target='.rawurlencode('https://example.com/a'), maxDue: 1);
        $response = $this->post('source='.rawurlencode(Web::SOURCE).'&target='.rawurlencode(Web::TARGET), maxDue: 1);

        $this->assertAnswer($response, 429, 'Too many mentions are waiting to be verified; try again later.');
        self::assertSame('3600', $response->headers->get('Retry-After'));
    }

    public function testABodyTooLargeIsRefusedUnread(): void
    {
        $this->assertAnswer($this->post('source='.str_repeat('a', ReceiveController::MAX_BODY)), 413, 'The body is too large.');
        self::assertSame(400, $this->post(str_pad('source=', ReceiveController::MAX_BODY, 'a'))->getStatusCode());
    }

    #[TestWith(['application/json'])]
    #[TestWith(['multipart/form-data; boundary=x'])]
    #[TestWith([''])]
    public function testAnotherMediaTypeIsRefused(string $type): void
    {
        $this->assertAnswer($this->post('source=a&target=b', $type), 415, 'The body must be application/x-www-form-urlencoded.');
    }
}
