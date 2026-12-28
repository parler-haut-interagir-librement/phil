<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Closure;
use Phil\ActivitypubBundle\Application\Signature\FetchSigner;
use Phil\ActivitypubBundle\Application\Signature\HttpSigner;
use Phil\ActivitypubBundle\Domain\Exception\ActorNotFound;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Handle;
use Phil\ActivitypubBundle\Infrastructure\Http\LocalhostHttp;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpDocuments;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpRemoteActors;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpTransport;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpWebFinger;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(ActorNotFound::class)]
#[CoversClass(FetchSigner::class)]
#[CoversClass(LocalhostHttp::class)]
#[CoversClass(SafeHttpDocuments::class)]
#[CoversClass(SafeHttpRemoteActors::class)]
#[CoversClass(SafeHttpTransport::class)]
#[CoversClass(SafeHttpWebFinger::class)]
final class RemoteServersTest extends TestCase
{
    private const string KEY = Federation::REMOTE.'/main-key';

    private const string LOCALHOST = 'http://localhost:8000/users/bob';

    /** @var list<array{string, string, list<string>, mixed, mixed}> */
    private array $requests = [];

    /**
     * The headers of HttpSigner hold a Host, which the client refuses to be given: a delivery must leave all the same,
     * to the host that was signed, which the client writes from the address.
     */
    public function testADeliveryLeavesWithTheHeadersOfItsSignature(): void
    {
        $inbox = Address::of('https://remote.example:8443/inbox');
        $headers = new HttpSigner()->sign(Federation::local(), 'POST', $inbox, '{}', Federation::at());
        self::assertSame('remote.example:8443', $headers['Host']);

        self::assertSame(202, new SafeHttpTransport(Federation::client($this->answer(new MockResponse('', ['http_code' => 202]))))->post($inbox, $headers, '{}'));

        [$method, $url, $sent] = $this->requests[0];
        self::assertSame(['POST', 'https://remote.example:8443/inbox'], [$method, $url]);
        self::assertSame([], array_values(array_filter($sent, static fn (string $header): bool => 0 === stripos($header, 'host:'))));
        self::assertContains('Signature: '.$headers['Signature'], $sent);
    }

    public function testADeliveryFollowsNoRedirect(): void
    {
        $client = Federation::client([new MockResponse('', ['http_code' => 307, 'redirect_url' => 'https://other.example/inbox', 'response_headers' => ['Location' => 'https://other.example/inbox']])]);

        self::assertSame(308, new SafeHttpTransport($client)->post(Address::of('https://remote.example/inbox'), [], '{}'));
    }

    public function testADocumentIsReadWithoutSignatureByDefault(): void
    {
        $document = new SafeHttpDocuments(Federation::client($this->answer(Federation::json(['a' => 'b']))))->read(Address::of(Federation::REMOTE), 'application/json', ['application/activity+json']);

        self::assertSame(['a' => 'b'], $document);
        self::assertSame([], $this->signatures(0));
    }

    public function testADocumentIsReadInTheNameOfAnActor(): void
    {
        $documents = new SafeHttpDocuments(Federation::client($this->answer(Federation::json([], 401), Federation::json(['a' => 'b']), Federation::json(['a' => 'c']))), $this->signer('alice'));

        self::assertSame(['a' => 'b'], $documents->read(Address::of(Federation::REMOTE.'#main-key'), 'application/json', ['application/activity+json']));
        self::assertSame([Federation::REMOTE, Federation::REMOTE], [$this->requests[0][1], $this->requests[1][1]]);
        self::assertCount(2, $this->signatures(0));
        self::assertCount(1, $this->signatures(1));

        self::assertSame(['a' => 'c'], $documents->read(Address::of(Federation::REMOTE), 'application/json', ['application/activity+json'], false));
        self::assertSame([], $this->signatures(2));
    }

    public function testTheActorThatReadsMustExist(): void
    {
        $this->expectExceptionObject(new RuntimeException('"phil_activitypub.fetch_actor" names "site", an actor LocalActors does not return.'));

        new SafeHttpDocuments(Federation::client([]), $this->signer('site'))->read(Address::of(Federation::REMOTE), 'application/json', []);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function keysApart(): iterable
    {
        $key = ['id' => self::KEY, 'owner' => Federation::REMOTE, 'publicKeyPem' => 'x'];

        yield 'the key alone' => [$key];
        yield 'the key inside a stub of its actor' => [['id' => Federation::REMOTE, 'publicKey' => $key]];
    }

    /**
     * @param array<string, mixed> $document
     */
    #[DataProvider('keysApart')]
    public function testAKeyPublishedApartLeadsToItsOwner(array $document): void
    {
        $actor = new SafeHttpRemoteActors(Federation::client($this->answer(Federation::json($document), Federation::json(Federation::remoteDocument()))))->fetch(Address::of(self::KEY));

        self::assertSame(Federation::REMOTE, $actor->id->value);
        self::assertSame([self::KEY, Federation::REMOTE], array_column($this->requests, 1));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, InvalidDocument}>
     */
    public static function badKeysApart(): iterable
    {
        $mismatch = InvalidDocument::idMismatch(self::KEY, Federation::REMOTE);

        yield 'an owner on another server' => [['id' => self::KEY, 'owner' => 'https://other.example/users/eve'], InvalidDocument::missing('type')];
        yield 'an owner that is the key' => [['id' => self::KEY, 'owner' => self::KEY], InvalidDocument::missing('type')];
        yield 'an owner that is no address' => [['id' => self::KEY, 'owner' => 'bob'], InvalidDocument::notAnAddress('owner', 'bob')];
        yield 'a key of another address' => [['id' => Federation::REMOTE, 'publicKey' => ['id' => Federation::REMOTE.'/other', 'owner' => Federation::REMOTE]], $mismatch];
        yield 'a key without owner' => [['id' => Federation::REMOTE, 'publicKey' => ['id' => self::KEY]], $mismatch];
    }

    /**
     * @param array<string, mixed> $document
     */
    #[DataProvider('badKeysApart')]
    public function testAKeyPublishedApartThatLeadsNowhereIsRefused(array $document, InvalidDocument $exception): void
    {
        try {
            new SafeHttpRemoteActors(Federation::client($this->answer(Federation::json($document))))->fetch(Address::of(self::KEY));
            self::fail('The key was accepted.');
        } catch (InvalidDocument $invalidDocument) {
            self::assertSame($exception->getMessage(), $invalidDocument->getMessage());
        }

        self::assertCount(1, $this->requests);
    }

    public function testAHandleLeadsToItsActor(): void
    {
        $links = [
            'text',
            ['rel' => 'self', 'type' => 'text/html', 'href' => 'https://remote.example/@bob'],
            ['rel' => 'self', 'type' => 'application/activity+json'],
            ['rel' => 'alternate', 'type' => 'application/activity+json', 'href' => 'https://remote.example/a'],
            ['rel' => 'self', 'href' => 'https://remote.example/b'],
            ['rel' => 'self', 'type' => 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"', 'href' => Federation::REMOTE],
        ];

        self::assertSame(Federation::REMOTE, $this->resolve(Federation::json(['links' => $links], type: 'application/jrd+json'))->value);
        self::assertSame('https://remote.example/.well-known/webfinger?resource=acct%3Abob%40remote.example', $this->requests[0][1]);
        self::assertContains('Accept: application/jrd+json, application/json', $this->requests[0][2]);
        self::assertSame([], $this->signatures(0));
        self::assertSame(Federation::REMOTE, $this->resolve(Federation::json(['links' => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => Federation::REMOTE]]], type: 'application/json'))->value);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, int}>
     */
    public static function unknownHandles(): iterable
    {
        yield 'not found' => [[], 404];
        yield 'gone' => [[], 410];
        yield 'no links' => [['subject' => 'x'], 200];
        yield 'links that are text' => [['links' => 'x'], 200];
        yield 'no actor' => [['links' => []], 200];
        yield 'not an object' => [['a', 'b'], 200];
    }

    /**
     * @param array<array-key, mixed> $document
     */
    #[DataProvider('unknownHandles')]
    public function testAHandleOfNobodyIsSaidSo(array $document, int $status): void
    {
        $this->expectExceptionObject(ActorNotFound::handle('bob@remote.example'));

        $this->resolve(Federation::json($document, $status, 'application/json'));
    }

    public function testAServerInTroubleIsNotAMissingActor(): void
    {
        $this->expectException(RemoteUnreachable::class);

        $this->resolve(Federation::json([], 500));
    }

    public function testWebFingerNeverReachesAPrivateAddress(): void
    {
        $this->expectException(RemoteUnreachable::class);

        new SafeHttpWebFinger(new SafeHttpDocuments(Federation::client([])))->resolve(Handle::fromString('@bob@private.example'));
    }

    public function testLocalhostIsReachedWhenTheSiteIsDebugged(): void
    {
        $localhost = $this->localhost($this->answer(Federation::json(['id' => self::LOCALHOST]), new MockResponse('', ['http_code' => 202]), Federation::json(['links' => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => self::LOCALHOST]]])));
        $documents = new SafeHttpDocuments(Federation::client([]), localhost: $localhost);

        self::assertSame(['id' => self::LOCALHOST], $documents->read(Address::of(self::LOCALHOST), 'application/json', []));
        self::assertSame(202, new SafeHttpTransport(Federation::client([]), $localhost)->post(Address::of(self::LOCALHOST), ['Host' => 'x', 'A' => 'b'], '{}'));
        self::assertSame(self::LOCALHOST, new SafeHttpWebFinger($documents, true)->resolve(Handle::fromString('@bob@localhost:8000'))->value);

        self::assertSame(['GET', self::LOCALHOST], \array_slice($this->requests[0], 0, 2));
        self::assertContains('Accept: application/json', $this->requests[0][2]);
        self::assertSame(['POST', self::LOCALHOST], \array_slice($this->requests[1], 0, 2));
        self::assertContains('A: b', $this->requests[1][2]);
        self::assertNotContains('Host: x', $this->requests[1][2]);
        self::assertSame('{}', $this->requests[1][3]);
        self::assertSame(['max_redirects' => 0, 'timeout' => 1.5, 'max_duration' => 3.0], $this->requests[1][4]);
        self::assertStringStartsWith('http://localhost:8000/.well-known/webfinger', $this->requests[2][1]);
    }

    public function testAnActorIsReadSignedWhenTheSiteHasASigner(): void
    {
        new SafeHttpDocuments(Federation::client($this->answer(Federation::json(['a' => 'b']))), $this->signer('alice'))->readActivity(Address::of(Federation::REMOTE));

        self::assertCount(2, $this->signatures(0));
    }

    public function testTheActorsOfLocalhostAreReadUnderTheSameRules(): void
    {
        $document = ['id' => self::LOCALHOST];
        $documents = new SafeHttpDocuments(Federation::client([]), localhost: $this->localhost([Federation::json($document), Federation::json($document, type: 'application/json')]));

        self::assertSame($document, $documents->readActivity(Address::of(self::LOCALHOST)));

        $this->expectExceptionObject(RemoteUnreachable::status(self::LOCALHOST, 200));

        $documents->readActivity(Address::of(self::LOCALHOST));
    }

    public function testTheReadingOfLocalhostIsSignedToo(): void
    {
        new SafeHttpDocuments(Federation::client([]), $this->signer('alice'), $this->localhost($this->answer(Federation::json(['a' => 'b']))))->read(Address::of(self::LOCALHOST), 'application/json', []);

        self::assertCount(2, $this->signatures(0));
    }

    public function testAnotherServerNeverGoesThroughTheLocalhostClient(): void
    {
        $documents = new SafeHttpDocuments(Federation::client([Federation::json(['a' => 'b'])]), localhost: $this->localhost([]));

        self::assertSame(['a' => 'b'], $documents->read(Address::of(Federation::REMOTE), 'application/json', ['application/activity+json']));
        self::assertSame(202, new SafeHttpTransport(Federation::client([new MockResponse('', ['http_code' => 202])]), $this->localhost([]))->post(Address::of(Federation::REMOTE), [], '{}'));

        $this->expectExceptionObject(RemoteUnreachable::at(Federation::REMOTE));

        $this->localhost([Federation::json([])])->request('GET', Address::of(Federation::REMOTE), []);
    }

    public function testLocalhostIsRefusedOutsideDebugging(): void
    {
        $this->expectException(RemoteUnreachable::class);

        new SafeHttpTransport(Federation::client([]))->post(Address::of(self::LOCALHOST), [], '{}');
    }

    public function testAHandleOnLocalhostIsReadByHttpsOutsideDebugging(): void
    {
        $this->expectException(RemoteUnreachable::class);
        $this->expectExceptionMessageIsOrContains('https://localhost:8000/');

        new SafeHttpWebFinger(new SafeHttpDocuments(Federation::client([])))->resolve(Handle::fromString('@bob@localhost:8000'));
    }

    public function testAnAnswerOfLocalhostIsReadUpToItsLimit(): void
    {
        self::assertSame(['status' => 500, 'body' => str_repeat('a', 200), 'type' => null], $this->localhost([new MockResponse(str_repeat('a', 200), ['http_code' => 500])])->request('GET', Address::of(self::LOCALHOST), []));

        $this->expectExceptionObject(RemoteUnreachable::at(self::LOCALHOST));

        $this->localhost([new MockResponse([str_repeat('a', 200), 'a'])])->request('GET', Address::of(self::LOCALHOST), []);
    }

    public function testALocalhostThatDoesNotAnswerIsUnreachable(): void
    {
        try {
            $this->localhost([new MockResponse('', ['error' => 'refused'])])->request('GET', Address::of(self::LOCALHOST), []);
            self::fail('Nothing answered.');
        } catch (RemoteUnreachable $remoteUnreachable) {
            self::assertNull($remoteUnreachable->status);
            self::assertNotNull($remoteUnreachable->getPrevious());
        }
    }

    private function resolve(MockResponse $response): Address
    {
        return new SafeHttpWebFinger(new SafeHttpDocuments(Federation::client($this->answer($response)), $this->signer('alice')))->resolve(Handle::fromString('@bob@remote.example'));
    }

    private function signer(string $username): FetchSigner
    {
        return new FetchSigner(new Actors(Federation::local()), Federation::knock(), $username);
    }

    /**
     * @param list<MockResponse>|Closure(string, string, array<string, mixed>): MockResponse $responses
     */
    private function localhost(array|Closure $responses): LocalhostHttp
    {
        return new LocalhostHttp(new MockHttpClient($responses), 1.5, 200);
    }

    /**
     * Answers in turn, and keeps the requests.
     *
     * @return Closure(string, string, array<string, mixed>): MockResponse
     */
    private function answer(MockResponse ...$responses): Closure
    {
        return function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $headers = \is_array($options['headers'] ?? null) ? array_values(array_filter($options['headers'], \is_string(...))) : [];
            $this->requests[] = [$method, $url, $headers, $options['body'] ?? null, array_intersect_key($options, ['max_redirects' => true, 'timeout' => true, 'max_duration' => true])];

            return array_shift($responses) ?? throw new RuntimeException('One request too many.');
        };
    }

    /**
     * @return list<string> the signature headers of a request: two by RFC 9421, one by the older draft
     */
    private function signatures(int $request): array
    {
        return array_values(array_filter($this->requests[$request][2], static fn (string $header): bool => str_starts_with($header, 'Signature')));
    }
}
