<?php

declare(strict_types=1);

namespace Phil\CommerceSyndicationBundle\Tests\Unit\Infrastructure;

use ArrayObject;
use Closure;
use DateTimeImmutable;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceBundle\Infrastructure\Doctrine\RetriedTransaction;
use Phil\CommerceSyndicationBundle\Application\Inbox;
use Phil\CommerceSyndicationBundle\Infrastructure\Http\HttpClientTransport;
use Phil\CommerceSyndicationBundle\Infrastructure\Http\SyndicationWebhookController;
use Phil\CommerceSyndicationBundle\Tests\Unit\Support\Database;
use Phil\CommerceSyndicationBundle\Tests\Unit\Support\InMemorySyndication;
use Phil\CommerceSyndicationBundle\Tests\Unit\Support\Partners;
use Phil\SafeHttp\SafeHttpClient;
use Phil\StandardWebhooks\Signer;
use Phil\StandardWebhooks\WebhookId;
use Phil\StandardWebhooks\WebhookTimestamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(SyndicationWebhookController::class)]
#[CoversClass(HttpClientTransport::class)]
final class HttpTest extends TestCase
{
    /** @var ArrayObject<int, array{string, string, mixed, bool, bool}> */
    private ArrayObject $sent;

    private int $committed = 0;

    private int $rolledBack = 0;

    #[Override]
    protected function setUp(): void
    {
        $this->sent = new ArrayObject();
    }

    public function testAnAppliedMessageIsFlushedAndAcknowledged(): void
    {
        [$controller, $store] = $this->controller();

        $response = $controller($this->request('msg_1', '{"type":"product.updated","timestamp":"2026-11-03T09:00:00.000000+00:00","audience":"shop","data":{"sku":"TEA-1","name":"Tea","currency":"CAD","retail":100,"cost":70,"tax_category":"food","available":1,"active":true}}'), 'supplier');

        self::assertSame(204, $response->getStatusCode());
        self::assertNotNull($store->findProduct('supplier', 'TEA-1'));
        self::assertSame([1, 0], [$this->committed, $this->rolledBack]);
    }

    public function testAnUnknownPartnerIsNotFound(): void
    {
        [$controller] = $this->controller();

        self::assertSame(404, $controller($this->request('msg_1', '{"type":"x.y","audience":"shop"}'), 'nobody')->getStatusCode());
    }

    public function testARefusedMessageIsABadRequest(): void
    {
        [$controller] = $this->controller();

        self::assertSame(400, $controller($this->request('msg_1', '{"type":"order.forwarded","audience":"shop","data":{}}'), 'supplier')->getStatusCode());
        self::assertSame(400, $controller(Request::create('/', 'POST', content: '{}'), 'supplier')->getStatusCode());
        self::assertSame(400, $controller($this->request('msg_1', '{"type":"x.y","audience":"elsewhere"}'), 'supplier')->getStatusCode());
        self::assertSame([0, 2], [$this->committed, $this->rolledBack]);
    }

    public function testABodyPastTheLimitIsReadToOneBytePastItAndNoFurther(): void
    {
        [$controller] = $this->controller();
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat(' ', SyndicationWebhookController::MAX_BYTES + 4096));
        rewind($stream);
        $request = Request::create('/syndication/supplier', 'POST', content: $stream);
        $request->headers->remove('Content-Length');

        self::assertSame(413, $controller($request, 'supplier')->getStatusCode());
        self::assertSame(SyndicationWebhookController::MAX_BYTES + 1, ftell($stream));
        self::assertSame(400, $controller(Request::create('/', 'POST', content: str_repeat(' ', SyndicationWebhookController::MAX_BYTES)), 'supplier')->getStatusCode());
    }

    public function testALengthDeclaredPastTheLimitIsRefusedUnread(): void
    {
        [$controller] = $this->controller();
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, '{}');
        rewind($stream);
        $request = Request::create('/syndication/supplier', 'POST', server: ['CONTENT_LENGTH' => (string) (SyndicationWebhookController::MAX_BYTES + 1)], content: $stream);

        self::assertSame(413, $controller($request, 'supplier')->getStatusCode());
        self::assertSame(0, ftell($stream));
    }

    public function testTheTransportPostsToAPublicHostAndAnswersTheStatus(): void
    {
        $transport = $this->transport([new MockResponse('', ['http_code' => 202])]);

        self::assertSame(202, $transport->send('https://reseller.example/in', ['content-type' => 'application/json', 'webhook-id' => 'msg_1'], '{}'));
        self::assertCount(1, $this->sent);
        self::assertSame(['POST', 'https://reseller.example/in', '{}', true, true], $this->sent[0] ?? null);
    }

    public function testTheLimitsOfADeliveryAreTenSecondsNoRedirectAndTheSizeAnInboxTakes(): void
    {
        $limits = HttpClientTransport::limits();

        self::assertSame([10.0, 10.0, SyndicationWebhookController::MAX_BYTES, 0, 'PhilCommerceSyndication/0.1'], [$limits->timeout, $limits->maxDuration, $limits->maxBytes, $limits->maxRedirects, $limits->userAgent]);
        self::assertSame('Shop/2.0', HttpClientTransport::limits('Shop/2.0')->userAgent);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function privateEndpoints(): iterable
    {
        yield 'a host of a private network' => ['https://internal.example/in'];
        yield 'a host of the loopback' => ['https://loopback.example/in'];
        yield 'a link-local host, the cloud metadata endpoint' => ['https://metadata.example/in'];
        yield 'an IP address of a private network' => ['https://10.0.0.7/in'];
        yield 'the loopback by name' => ['https://localhost/in'];
        yield 'plain http' => ['http://reseller.example/in'];
    }

    #[DataProvider('privateEndpoints')]
    public function testAnEndpointOfAPrivateNetworkIsNeverReached(string $endpoint): void
    {
        self::assertSame(0, $this->transport([new MockResponse('', ['http_code' => 204])])->send($endpoint, ['webhook-id' => 'msg_1'], '{}'));
        self::assertCount(0, $this->sent);
    }

    public function testARedirectToAPrivateNetworkIsNotFollowed(): void
    {
        $transport = $this->transport([
            new MockResponse('', ['http_code' => 307, 'response_headers' => ['Location' => 'https://internal.example/admin']]),
            new MockResponse('', ['http_code' => 204]),
        ]);

        self::assertSame(0, $transport->send('https://reseller.example/in', ['webhook-id' => 'msg_1'], '{}'));
        self::assertCount(1, $this->sent);
        self::assertSame('https://reseller.example/in', ($this->sent[0] ?? null)[1] ?? null);
    }

    public function testNoAnswerIsZero(): void
    {
        self::assertSame(0, $this->transport([new MockResponse('', ['error' => 'Connection refused'])])->send('https://reseller.example/in', [], '{}'));
    }

    public function testTheTransportResetsItsClient(): void
    {
        $inner = new class(new MockHttpClient()) implements HttpClientInterface, ResetInterface {
            use DecoratorTrait;

            public int $resets = 0;

            public function reset(): void
            {
                ++$this->resets;
            }
        };

        new HttpClientTransport(new SafeHttpClient($inner, HttpClientTransport::limits()))->reset();

        self::assertSame(1, $inner->resets);
    }

    /**
     * A transport over a mock client, its host names pinned so that no test resolves a name.
     *
     * @param list<MockResponse> $responses
     */
    private function transport(array $responses): HttpClientTransport
    {
        $sent = $this->sent;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use ($sent, &$responses): MockResponse {
            $headers = $options['headers'] ?? null;
            $sent[] = [$method, $url, $options['body'] ?? null, \is_array($headers) && \in_array('webhook-id: msg_1', $headers, true), \is_array($headers) && \in_array('User-Agent: PhilCommerceSyndication/0.1', $headers, true)];

            return array_shift($responses) ?? new MockResponse('');
        });

        return new HttpClientTransport(new SafeHttpClient($client, HttpClientTransport::limits(), [
            'reseller.example' => '93.184.215.14',
            'internal.example' => '10.0.0.7',
            'loopback.example' => '127.0.0.1',
            'metadata.example' => '169.254.169.254',
        ]));
    }

    /**
     * @return array{SyndicationWebhookController, InMemorySyndication}
     */
    private function controller(): array
    {
        $store = new InMemorySyndication();
        $store->addPartner(Partners::supplier());

        // A message is applied in a transaction of its own, committed or rolled back.
        $ended = function (bool $committed): void {
            $committed ? ++$this->committed : ++$this->rolledBack;
        };
        $entityManager = new class(Database::entityManager(), $ended) extends EntityManagerDecorator {
            /**
             * @param Closure(bool): void $ended
             */
            public function __construct(EntityManagerInterface $wrapped, private readonly Closure $ended)
            {
                parent::__construct($wrapped);
            }

            #[Override]
            public function commit(): void
            {
                parent::commit();
                ($this->ended)(true);
            }

            #[Override]
            public function rollback(): void
            {
                parent::rollback();
                ($this->ended)(false);
            }
        };
        $inbox = new Inbox($store, $store, $store, $store, $store, 'shop', 300);

        return [new SyndicationWebhookController($inbox, new RetriedTransaction($entityManager), new MockClock('2026-11-03 10:00:00')), $store];
    }

    private function request(string $id, string $body): Request
    {
        $headers = new Signer()->sign(WebhookId::fromString($id), WebhookTimestamp::fromDateTime(new DateTimeImmutable('2026-11-03 10:00:00 UTC')), $body, Partners::supplierKey())->toArray();
        $server = [];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return Request::create('/syndication/supplier', 'POST', server: $server, content: $body);
    }
}
