<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderAppleBundle\Application\LinkedSessions;
use Phil\IdentityProviderAppleBundle\Application\NotificationReader;
use Phil\IdentityProviderAppleBundle\Application\NotificationReceiver;
use Phil\IdentityProviderAppleBundle\Application\NotificationSettings;
use Phil\IdentityProviderAppleBundle\Application\ReplayGuard;
use Phil\IdentityProviderAppleBundle\Infrastructure\Http\NotificationController;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\NotificationHarness;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\RefusingPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(NotificationController::class)]
final class NotificationControllerTest extends TestCase
{
    public function testANotificationActedOnIsAnswered200(): void
    {
        $harness = new NotificationHarness();
        $response = new NotificationController($harness->receiver)($this->request(NotificationHarness::body('consent-revoked'), 'application/json; charset=utf-8'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame([], $harness->openSessions());
    }

    public function testATypeInUppercaseIsAccepted(): void
    {
        self::assertSame(Response::HTTP_OK, new NotificationController(new NotificationHarness()->receiver)($this->request(NotificationHarness::body('email-enabled'), ' Application/JSON '))->getStatusCode());
    }

    #[DataProvider('refused')]
    public function testARefusedNotificationIsAnswered400(string $body, ?string $type, string $description): void
    {
        $response = new NotificationController(new NotificationHarness()->receiver)($this->request($body, $type));

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame(['error' => 'invalid_notification', 'description' => $description], json_decode((string) $response->getContent(), true));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no type' => ['{}', null, 'The body is not application/json.'];
        yield 'a form' => ['payload=a', 'application/x-www-form-urlencoded', 'The body is not application/json.'];
        yield 'a body too long' => [str_repeat(' ', NotificationReader::MAX_LENGTH + 1), 'application/json', 'The body is too long.'];
        yield 'no payload' => ['{"a":1}', 'application/json', 'The body carries no payload.'];
    }

    public function testABodyDeclaredTooLongIsRefusedBeforeItIsRead(): void
    {
        $request = $this->request(NotificationHarness::body('email-enabled'), 'application/json');
        $request->headers->set('Content-Length', (string) (NotificationReader::MAX_LENGTH + 1));

        $response = new NotificationController(new NotificationHarness()->receiver)($request);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame(['error' => 'invalid_notification', 'description' => 'The body is too long.'], json_decode((string) $response->getContent(), true));
    }

    public function testABodyOfTheLongestLengthIsRead(): void
    {
        $body = NotificationHarness::body('email-enabled');
        $response = new NotificationController(new NotificationHarness()->receiver)($this->request($body.str_repeat(' ', NotificationReader::MAX_LENGTH - \strlen($body)), 'application/json'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testKeysThatCannotBeReadAreAnswered503(): void
    {
        $harness = new NotificationHarness();
        $harness->apple->answers[FakeApple::KEYS] = FakeApple::json('{}', 500);

        $this->assertRetried(new NotificationController($harness->receiver)($this->request(NotificationHarness::body('account-deleted'), 'application/json')));
    }

    public function testAMarkNotSavedIsAnswered503(): void
    {
        $harness = new NotificationHarness();
        $receiver = new NotificationReceiver($harness->reader, new ReplayGuard(new RefusingPool(), new LockFactory(new InMemoryStore())), new LinkedSessions($harness->identities, $harness->accounts), new NotificationSettings([FakeApple::SERVICES_ID]));

        $this->assertRetried(new NotificationController($receiver)($this->request(NotificationHarness::body('account-deleted'), 'application/json')));
    }

    public function testTheEndpointIsNotFoundWhileTheReceiverIsOff(): void
    {
        $this->expectExceptionObject(new NotFoundHttpException('The receiver of notifications is off.'));

        new NotificationController()($this->request('{}', 'application/json'));
    }

    private function assertRetried(Response $response): void
    {
        self::assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode());
        self::assertSame('60', $response->headers->get('Retry-After'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('', $response->getContent());
    }

    private function request(string $body, ?string $type): Request
    {
        $request = Request::create('/identity/apple/notifications', 'POST', content: $body);

        if (null === $type) {
            $request->headers->remove('Content-Type');
        } else {
            $request->headers->set('Content-Type', $type);
        }

        return $request;
    }
}
