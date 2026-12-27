<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Phil\ActivitypubBundle\Application\Event\ActivityReceived;
use Phil\ActivitypubBundle\Application\Followers;
use Phil\ActivitypubBundle\Application\Follows;
use Phil\ActivitypubBundle\Application\Inbox;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Application\Signature\HttpSignatureVerifier;
use Phil\ActivitypubBundle\Application\WebFinger;
use Phil\ActivitypubBundle\Infrastructure\Http\ActorController;
use Phil\ActivitypubBundle\Infrastructure\Http\InboxController;
use Phil\ActivitypubBundle\Infrastructure\Http\WebFingerController;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowerStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowingStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowRequestStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySeenSignatureStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Dispatcher;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Remotes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(WebFingerController::class)]
#[CoversClass(ActorController::class)]
#[CoversClass(InboxController::class)]
final class ControllersTest extends TestCase
{
    private Dispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->dispatcher = new Dispatcher();
    }

    public function testWebFingerAnswersWithCors(): void
    {
        $response = $this->webFinger()(Request::create('/.well-known/webfinger?resource=acct:alice@example.com'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/jrd+json', $response->headers->get('Content-Type'));
        self::assertSame('*', $response->headers->get('Access-Control-Allow-Origin'));
        self::assertSame(new WebFinger(new Actors(Federation::local()), ['example.com'])->resolve('acct:alice@example.com'), json_decode((string) $response->getContent(), true));
    }

    public function testWebFingerNeedsAResource(): void
    {
        self::assertSame(400, $this->webFinger()(Request::create('/.well-known/webfinger'))->getStatusCode());
    }

    public function testWebFingerDoesNotFindAnUnknownActor(): void
    {
        self::assertSame(404, $this->webFinger()(Request::create('/.well-known/webfinger?resource=acct:bob@example.com'))->getStatusCode());
    }

    public function testAnActorDocumentIsServed(): void
    {
        $response = new ActorController(new Actors(Federation::local()))('alice');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/activity+json', $response->headers->get('Content-Type'));
        self::assertStringContainsString('"id":"https://example.com/actors/alice"', (string) $response->getContent());
        self::assertSame(Federation::local()->actor->toJsonLd(), json_decode((string) $response->getContent(), true));
    }

    public function testAnUnknownActorIsNotFound(): void
    {
        self::assertSame(404, new ActorController(new Actors(Federation::local()))('bob')->getStatusCode());
    }

    public function testAnInboxAcceptsASignedActivity(): void
    {
        $response = $this->inbox()($this->post($this->like(), '/actors/alice/inbox'), 'alice');

        self::assertSame(202, $response->getStatusCode());
        $event = $this->dispatcher->events[0];
        self::assertInstanceOf(ActivityReceived::class, $event);
        self::assertSame('alice', $event->recipient?->actor->preferredUsername);
    }

    public function testTheSharedInboxHasNoRecipient(): void
    {
        self::assertSame(202, $this->inbox()($this->post($this->like()))->getStatusCode());
        $event = $this->dispatcher->events[0];
        self::assertInstanceOf(ActivityReceived::class, $event);
        self::assertNull($event->recipient);
    }

    public function testTheInboxOfAnUnknownActorIsNotFound(): void
    {
        self::assertSame(404, $this->inbox()($this->post($this->like(), '/actors/bob/inbox'), 'bob')->getStatusCode());
        self::assertSame([], $this->dispatcher->events);
    }

    public function testAMalformedActivityIsABadRequest(): void
    {
        self::assertSame(400, $this->inbox()($this->post('{"type":"Like"}'))->getStatusCode());
    }

    public function testAFalseSignatureIsUnauthorised(): void
    {
        $request = $this->post($this->like());
        $request->headers->set('Signature', 'keyId="'.Federation::REMOTE.'#main-key",signature="c2lnbg=="');

        self::assertSame(401, $this->inbox()($request)->getStatusCode());
    }

    public function testABlockedServerIsForbidden(): void
    {
        self::assertSame(403, $this->inbox(new InstancePolicy(['remote.example']))($this->post($this->like()))->getStatusCode());
    }

    public function testATooLargeBodyIsRefused(): void
    {
        self::assertSame(413, $this->inbox(maxBytes: 10)($this->post($this->like()))->getStatusCode());
    }

    public function testABodyAtTheLimitIsRead(): void
    {
        $body = $this->like();

        self::assertSame(202, $this->inbox(maxBytes: \strlen($body))($this->post($body))->getStatusCode());
    }

    public function testRepeatedHeadersAreJoined(): void
    {
        $request = $this->post($this->like());
        $request->headers->set('Date', [(string) $request->headers->get('Date'), 'Mon, 07 Dec 2026 12:00:01 GMT']);

        self::assertSame(401, $this->inbox()($request)->getStatusCode());
    }

    private function like(): string
    {
        return json_encode(['id' => 'https://remote.example/likes/1', 'type' => 'Like', 'actor' => Federation::REMOTE, 'object' => 'https://example.com/posts/1'], \JSON_THROW_ON_ERROR);
    }

    private function post(string $body, string $path = '/inbox'): Request
    {
        $signed = Federation::signed($body, 'https://example.com'.$path);
        $request = Request::create('https://example.com'.$path, 'POST', content: $body);

        foreach ($signed->headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $request;
    }

    private function webFinger(): WebFingerController
    {
        return new WebFingerController(new WebFinger(new Actors(Federation::local()), ['example.com']));
    }

    private function inbox(InstancePolicy $policy = new InstancePolicy(), int $maxBytes = 1_048_576): InboxController
    {
        $followers = new InMemoryFollowerStore();
        $actors = new Actors(Federation::local());
        $outbox = new Outbox($followers, new InMemoryDeliveryQueue());
        $inbox = new Inbox(
            new HttpSignatureVerifier(new Remotes(Federation::remote()), new InMemorySeenSignatureStore(), new MockClock(Federation::at())),
            $policy,
            $actors,
            new Followers($followers, new InMemoryFollowRequestStore(), $outbox, $this->dispatcher, new MockClock(Federation::at())),
            new Follows(new InMemoryFollowingStore(), $outbox),
            $this->dispatcher,
        );

        return new InboxController($inbox, $actors, $maxBytes);
    }
}
