<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderGoogleBundle\Application\Event\DiscoveryDocumentServedStale;
use Phil\IdentityProviderGoogleBundle\Application\Event\SigningKeysServedStale;
use Phil\IdentityProviderGoogleBundle\Application\LinkedSessions;
use Phil\IdentityProviderGoogleBundle\Application\ReplayGuard;
use Phil\IdentityProviderGoogleBundle\Application\SecurityEventReceiver;
use Phil\IdentityProviderGoogleBundle\Application\SecurityEventTokenReader;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\CacheSubjectHolds;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Http\RiscController;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\FakeGoogle;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\RefusingPool;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\RiscHarness;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(RiscController::class)]
final class RiscControllerTest extends TestCase
{
    public function testATokenIsAcceptedAndActedOn(): void
    {
        $harness = new RiscHarness();
        $response = new RiscController($harness->receiver)($this->post(RiscHarness::token('risc/event-type/sessions-revoked')."\n", 'application/secevent+jwt; charset=utf-8'));

        self::assertSame(202, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame([], $harness->openSessions());
    }

    public function testTheOlderMediaTypeIsAccepted(): void
    {
        $harness = new RiscHarness();

        self::assertSame(202, new RiscController($harness->receiver)($this->post(RiscHarness::token('risc/event-type/verification'), ' Application/JWT'))->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function refused(): iterable
    {
        yield 'another media type' => ['x.y.z', 'application/json', 'invalid_request', 'The body is not application/secevent+jwt.'];
        yield 'no media type' => ['x.y.z', '', 'invalid_request', 'The body is not application/secevent+jwt.'];
        yield 'not a token' => ['nope', 'application/secevent+jwt', 'invalid_request', 'The body is not a security event token in the compact form.'];
        yield 'another audience' => [RiscHarness::token('risc/event-type/verification', claims: ['aud' => 'other']), 'application/secevent+jwt', 'invalid_audience', 'The token is not meant for this receiver.'];
    }

    #[DataProvider('refused')]
    public function testARefusedTokenIsAnsweredWithItsError(string $body, string $type, string $error, string $description): void
    {
        $response = new RiscController(new RiscHarness()->receiver)($this->post($body, $type));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['err' => $error, 'description' => $description], json_decode((string) $response->getContent(), true));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testABodyTooLongIsRefusedBeforeItIsRead(): void
    {
        $request = $this->post('x.y.z', 'application/secevent+jwt');
        $request->headers->set('Content-Length', '16385');

        $response = new RiscController(new RiscHarness()->receiver)($request);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['err' => 'invalid_request', 'description' => 'The body is too long.'], json_decode((string) $response->getContent(), true));
    }

    public function testABodyWithoutContentLengthIsReadToOneBytePastTheLimitAndNoFurther(): void
    {
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat(' ', SecurityEventTokenReader::MAX_LENGTH + 4096));
        rewind($stream);
        $request = Request::create('https://example.com/identity/google/risc', 'POST', content: $stream);
        $request->headers->set('Content-Type', 'application/secevent+jwt');
        $request->headers->remove('Content-Length');

        $response = new RiscController(new RiscHarness()->receiver)($request);

        self::assertSame(['err' => 'invalid_request', 'description' => 'The body is too long.'], json_decode((string) $response->getContent(), true));
        self::assertSame(SecurityEventTokenReader::MAX_LENGTH + 1, ftell($stream));

        $longest = new RiscController(new RiscHarness()->receiver)($this->post(str_repeat('a', SecurityEventTokenReader::MAX_LENGTH), 'application/secevent+jwt'));
        self::assertSame(['err' => 'invalid_request', 'description' => 'The body is not a security event token in the compact form.'], json_decode((string) $longest->getContent(), true));
    }

    public function testABodyOfTheLongestLengthIsRead(): void
    {
        $request = $this->post('nope', 'application/secevent+jwt');
        $request->headers->set('Content-Length', '16384');

        $response = new RiscController(new RiscHarness()->receiver)($request);

        self::assertSame(['err' => 'invalid_request', 'description' => 'The body is not a security event token in the compact form.'], json_decode((string) $response->getContent(), true));
    }

    public function testALengthThatIsNotANumberIsNotTooLong(): void
    {
        $request = $this->post('nope', 'application/secevent+jwt');
        $request->headers->set('Content-Length', 'abc');

        $response = new RiscController(new RiscHarness()->receiver)($request);

        self::assertSame(['err' => 'invalid_request', 'description' => 'The body is not a security event token in the compact form.'], json_decode((string) $response->getContent(), true));
    }

    public function testAHoldThatCannotBeWrittenAsksForARetry(): void
    {
        $harness = new RiscHarness();
        $receiver = new SecurityEventReceiver($harness->reader, new ReplayGuard($harness->cache, $harness->locks), new LinkedSessions($harness->identities, $harness->accounts), $harness->transmitter, new CacheSubjectHolds(new RefusingPool()));

        $response = new RiscController($receiver)($this->post(RiscHarness::token('risc/event-type/account-disabled', ['reason' => 'hijacking']), 'application/secevent+jwt'));

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('60', $response->headers->get('Retry-After'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testKeysThatCannotBeReadAskForARetry(): void
    {
        $harness = new RiscHarness();
        $harness->google->answers[FakeGoogle::RISC_CONFIGURATION] = new MockResponse('down', ['http_code' => 503]);

        $response = new RiscController($harness->receiver)($this->post(RiscHarness::token('risc/event-type/sessions-revoked'), 'application/secevent+jwt'));

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('60', $response->headers->get('Retry-After'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertCount(2, $harness->openSessions());
    }

    public function testKeysKeptLetTokensInForADayWhileGoogleIsDown(): void
    {
        $harness = new RiscHarness();
        /** @var list<SigningKeysServedStale> $served */
        $served = [];
        $harness->dispatcher->addListener(SigningKeysServedStale::class, static function (SigningKeysServedStale $event) use (&$served): void {
            $served[] = $event;
        });
        self::assertSame(202, new RiscController($harness->receiver)($this->post(RiscHarness::token('risc/event-type/verification'), 'application/secevent+jwt'))->getStatusCode());

        $harness->google->answers[FakeGoogle::JWKS] = new MockResponse('down', ['http_code' => 503]);
        $harness->clock->sleep(3600);
        $response = new RiscController($harness->receiver)($this->post(RiscHarness::token('risc/event-type/sessions-revoked'), 'application/secevent+jwt'));

        self::assertSame(202, $response->getStatusCode());
        self::assertSame([], $harness->openSessions());
        self::assertCount(1, $served);
        self::assertSame('risc', $served[0]->keys);
        self::assertSame(FakeGoogle::NOW + 3600 + 86_400, $served[0]->servedUntil->getTimestamp());

        $harness->clock->sleep(86_400);
        $late = new RiscController($harness->receiver)($this->post(RiscHarness::token('risc/event-type/verification', claims: ['iat' => FakeGoogle::NOW + 3600 + 86_400]), 'application/secevent+jwt'));

        self::assertSame(503, $late->getStatusCode());
    }

    public function testTheConfigurationDocumentKeptLetsTokensInPastItsDayWhileGoogleIsDown(): void
    {
        $harness = new RiscHarness();
        /** @var list<DiscoveryDocumentServedStale> $served */
        $served = [];
        $harness->dispatcher->addListener(DiscoveryDocumentServedStale::class, static function (DiscoveryDocumentServedStale $event) use (&$served): void {
            $served[] = $event;
        });
        self::assertSame(202, new RiscController($harness->receiver)($this->post(RiscHarness::token('risc/event-type/verification'), 'application/secevent+jwt'))->getStatusCode());

        $harness->google->answers[FakeGoogle::RISC_CONFIGURATION] = new MockResponse('down', ['http_code' => 503]);
        $harness->google->answers[FakeGoogle::JWKS] = new MockResponse('down', ['http_code' => 503]);
        $harness->clock->sleep(86_400 + 10);
        $harness->discovery->reset();

        $response = new RiscController($harness->receiver)($this->post(RiscHarness::token('risc/event-type/sessions-revoked', claims: ['iat' => FakeGoogle::NOW + 86_410]), 'application/secevent+jwt'));

        self::assertSame(202, $response->getStatusCode());
        self::assertSame([], $harness->openSessions());
        self::assertCount(1, $served);
        self::assertSame('risc', $served[0]->document);
        self::assertSame(FakeGoogle::NOW + 172_800, $served[0]->servedUntil->getTimestamp());
    }

    public function testTheEndpointIsNotFoundWhileTheReceiverIsOff(): void
    {
        $this->expectException(NotFoundHttpException::class);

        new RiscController()($this->post('x.y.z', 'application/secevent+jwt'));
    }

    private function post(string $body, string $type): Request
    {
        $request = Request::create('https://example.com/identity/google/risc', 'POST', content: $body);

        if ('' !== $type) {
            $request->headers->set('Content-Type', $type);
        } else {
            $request->headers->remove('Content-Type');
        }

        return $request;
    }
}
