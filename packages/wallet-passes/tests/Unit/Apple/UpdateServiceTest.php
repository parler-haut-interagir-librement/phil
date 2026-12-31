<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Apple;

use Closure;
use DateTimeImmutable;
use Phil\WalletPasses\Apple\AuthenticationTokens;
use Phil\WalletPasses\Apple\CurrentPass;
use Phil\WalletPasses\Apple\CurrentPasses;
use Phil\WalletPasses\Apple\PassPackager;
use Phil\WalletPasses\Apple\UpdateService;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Memory\InMemoryPassRegistry;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Phil\WalletPasses\Tests\Unit\Fixture\CollectingLogger;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(UpdateService::class)]
final class UpdateServiceTest extends TestCase
{
    private Authority $authority;

    private InMemoryPassRegistry $registry;

    private AuthenticationTokens $tokens;

    private CollectingLogger $logger;

    private UpdateService $service;

    private MockClock $clock;

    private DateTimeImmutable $changedAt;

    protected function setUp(): void
    {
        $this->clock = new MockClock('+1 minute');
        $this->authority = Authority::make();
        $this->registry = new InMemoryPassRegistry();
        $this->registry->add(Authority::TYPE, Passes::SERIAL, 'k1');

        $this->tokens = new AuthenticationTokens(['k1' => str_repeat('s', 32)]);
        $this->logger = new CollectingLogger();
        $this->changedAt = new DateTimeImmutable('2026-01-02T03:04:05Z');
        $passes = new readonly class(fn (): DateTimeImmutable => $this->changedAt) implements CurrentPasses {
            /** @param Closure(): DateTimeImmutable $changedAt */
            public function __construct(
                private Closure $changedAt,
            ) {
            }

            public function current(string $passType, string $serial): ?CurrentPass
            {
                return \in_array($serial, [Passes::SERIAL, 'mixed-up'], true) ? new CurrentPass(Passes::apple(), ($this->changedAt)()) : null;
            }
        };
        $this->service = new UpdateService($this->registry, $passes, $this->tokens, new PassPackager($this->authority->identity($this->clock), $this->clock), $this->clock, $this->logger);
    }

    protected function tearDown(): void
    {
        $this->authority->remove();
    }

    public function testADeviceRegistersThenUnregisters(): void
    {
        $request = $this->request('{"pushToken":"abcd"}');

        self::assertSame(201, $this->service->register($request, 'device', Authority::TYPE, Passes::SERIAL)->getStatusCode());
        self::assertSame(200, $this->service->register($this->request('{"pushToken":"abcd"}'), 'device', Authority::TYPE, Passes::SERIAL)->getStatusCode());
        self::assertSame(200, $this->service->unregister($this->request(), 'device', Authority::TYPE, Passes::SERIAL)->getStatusCode());
        self::assertNull($this->registry->changedSince('device', Authority::TYPE, null));
    }

    public function testAnUnknownPassAndAWrongTokenGetTheSameAnswer(): void
    {
        $wrong = $this->service->pass($this->request(token: str_repeat('0', 64)), Authority::TYPE, Passes::SERIAL);
        $unknown = $this->service->pass($this->request(), Authority::TYPE, 'unknown');
        $otherType = $this->service->pass($this->request(), 'pass.example.other', Passes::SERIAL);

        foreach ([$wrong, $unknown, $otherType] as $response) {
            self::assertSame(401, $response->getStatusCode());
            self::assertSame('', $response->getContent());
            self::assertSame($this->comparable($wrong), $this->comparable($response));
        }

        self::assertSame(401, $this->service->register(new Request(), 'device', Authority::TYPE, Passes::SERIAL)->getStatusCode());
        self::assertSame(401, $this->service->unregister(new Request(), 'device', Authority::TYPE, Passes::SERIAL)->getStatusCode());
    }

    public function testTheTokenComesInTheHeaderOfApple(): void
    {
        $token = $this->tokens->tokenFor(Authority::TYPE, Passes::SERIAL, 'k1');

        foreach (['Bearer '.$token, 'My ApplePass '.$token, 'ApplePass '.$token.' ', 'ApplePass '.$token."\n"] as $header) {
            $request = $this->request();
            $request->headers->set('Authorization', $header);
            $response = $this->service->pass($request, Authority::TYPE, Passes::SERIAL);

            self::assertSame(401, $response->getStatusCode());
            self::assertSame('ApplePass', $response->headers->get('WWW-Authenticate'));
        }
    }

    public function testABodyTooLargeOrMalformedIsRefused(): void
    {
        $status = fn (string $body): int => $this->service->register($this->request($body), 'device', Authority::TYPE, Passes::SERIAL)->getStatusCode();

        self::assertSame(413, $status(str_repeat(' ', 4097)));
        self::assertSame(400, $status('{'));
        self::assertSame(400, $status('"text"'));
        self::assertSame(400, $status('{"pushToken":"not a token"}'));
        self::assertSame(400, $status('{}'));
        self::assertSame(400, $status('{"pushToken":"abcd","more":'.str_repeat('[', 7).str_repeat(']', 7).'}'));
        self::assertSame(201, $status('{"pushToken":"abcd","more":'.str_repeat('[', 6).str_repeat(']', 6).'}'));
        self::assertSame(400, $this->service->unregister($this->request(), 'a/b', Authority::TYPE, Passes::SERIAL)->getStatusCode());
        self::assertSame(400, $this->service->register($this->request('{"pushToken":"abcd"}'), "device\n", Authority::TYPE, Passes::SERIAL)->getStatusCode());
        self::assertSame(400, $this->service->register($this->request('{"pushToken":"abcd"}'), 'a/b', Authority::TYPE, Passes::SERIAL)->getStatusCode());
    }

    public function testTheChangedPassesAreListedAfterTheTag(): void
    {
        $this->registry->register('device', 'abcd', Authority::TYPE, Passes::SERIAL);
        $changed = $this->service->changed(new Request(), 'device', Authority::TYPE);

        self::assertSame(200, $changed->getStatusCode());
        self::assertSame(['serialNumbers' => [Passes::SERIAL], 'lastUpdated' => '1'], json_decode((string) $changed->getContent(), true));
        self::assertSame(204, $this->service->changed(new Request(['passesUpdatedSince' => '1']), 'device', Authority::TYPE)->getStatusCode());
        self::assertSame(200, $this->service->changed(new Request(['passesUpdatedSince' => str_repeat('a', 255)]), 'device', Authority::TYPE)->getStatusCode());
        self::assertSame(400, $this->service->changed(new Request(['passesUpdatedSince' => str_repeat('a', 256)]), 'device', Authority::TYPE)->getStatusCode());
        self::assertSame(204, $this->service->changed(new Request(), 'unknown', Authority::TYPE)->getStatusCode());
        self::assertSame(400, $this->service->changed(new Request(['passesUpdatedSince' => ['1']]), 'device', Authority::TYPE)->getStatusCode());
    }

    public function testThePassIsGivenUnlessThePhoneHasIt(): void
    {
        $response = $this->service->pass($this->request(), Authority::TYPE, Passes::SERIAL);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/vnd.apple.pkpass', $response->headers->get('Content-Type'));
        self::assertSame('Fri, 02 Jan 2026 03:04:05 GMT', $response->headers->get('Last-Modified'));
        self::assertStringStartsWith('PK', (string) $response->getContent());

        $request = $this->request();
        $request->headers->set('If-Modified-Since', 'Fri, 02 Jan 2026 03:04:05 GMT');

        $same = $this->service->pass($request, Authority::TYPE, Passes::SERIAL);
        self::assertSame(304, $same->getStatusCode());
        self::assertSame('', $same->getContent());

        $request->headers->set('If-Modified-Since', 'Fri, 02 Jan 2026 03:04:04 GMT');
        self::assertSame(200, $this->service->pass($request, Authority::TYPE, Passes::SERIAL)->getStatusCode());
    }

    public function testAPassChangedTwiceInOneSecondIsGivenTwice(): void
    {
        $this->changedAt = $this->clock->now();
        $first = $this->service->pass($this->request(), Authority::TYPE, Passes::SERIAL);
        $second = $this->changedAt->getTimestamp();
        self::assertSame($second - 1, $first->getLastModified()?->getTimestamp());

        $request = $this->request();
        $request->headers->set('If-Modified-Since', $first->headers->get('Last-Modified'));
        self::assertSame(200, $this->service->pass($request, Authority::TYPE, Passes::SERIAL)->getStatusCode());

        $this->clock->sleep(1);
        $later = $this->service->pass($request, Authority::TYPE, Passes::SERIAL);
        self::assertSame(200, $later->getStatusCode());
        self::assertSame($second, $later->getLastModified()?->getTimestamp());
    }

    public function testAnotherPassThanTheOneAskedForIsNotGiven(): void
    {
        $this->registry->add(Authority::TYPE, 'mixed-up', 'k1');

        $this->expectException(PassRefused::class);
        $this->service->pass($this->request(serial: 'mixed-up'), Authority::TYPE, 'mixed-up');
    }

    public function testAPassTheApplicationNoLongerHasIsNotFound(): void
    {
        $this->registry->add(Authority::TYPE, 'gone', 'k1');

        self::assertSame(404, $this->service->pass($this->request(serial: 'gone'), Authority::TYPE, 'gone')->getStatusCode());
    }

    public function testTheLogIsKeptShortAndOnOneLine(): void
    {
        $logs = json_encode(['logs' => ["first\nfake line", 7, ...array_fill(0, 30, str_repeat('é', 600))]], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);

        self::assertSame(200, $this->service->log($this->post($logs))->getStatusCode());
        self::assertCount(20, $this->logger->lines);
        self::assertStringStartsWith('debug ', $this->logger->lines[0]);
        self::assertStringContainsString('first fake line', $this->logger->lines[0]);
        self::assertSame(500, mb_substr_count($this->logger->lines[1], 'é'));
        self::assertSame(400, $this->service->log($this->post('{}'))->getStatusCode());
        self::assertSame(413, $this->service->log($this->post(str_repeat(' ', 65_537)))->getStatusCode());
    }

    private function request(string $body = '', ?string $token = null, string $serial = Passes::SERIAL): Request
    {
        $request = $this->post($body);
        $request->setMethod('' === $body ? 'GET' : 'POST');
        $request->headers->set('Authorization', 'ApplePass '.($token ?? $this->tokens->tokenFor(Authority::TYPE, $serial, 'k1')));

        return $request;
    }

    private function post(string $body): Request
    {
        return Request::create('/', 'POST', content: $body);
    }

    /**
     * @return array<array-key, list<string|null>>
     */
    private function comparable(Response $response): array
    {
        $headers = $response->headers->all();
        unset($headers['date']);

        return $headers;
    }
}
