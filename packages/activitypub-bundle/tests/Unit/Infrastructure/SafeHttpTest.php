<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpDocuments;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpRemoteActors;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpTransport;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(SafeHttpDocuments::class)]
#[CoversClass(SafeHttpRemoteActors::class)]
#[CoversClass(SafeHttpTransport::class)]
#[CoversClass(RemoteUnreachable::class)]
final class SafeHttpTest extends TestCase
{
    public function testAnActorIsReadWithoutTheFragmentOfItsKey(): void
    {
        $requests = [];
        $client = Federation::client(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['headers']];

            return Federation::json(Federation::remoteDocument());
        });

        $actor = new SafeHttpRemoteActors($client)->fetch(Address::of(Federation::REMOTE.'#main-key'));

        self::assertSame(Federation::REMOTE, $actor->id->value);
        self::assertSame('GET', $requests[0][0]);
        self::assertSame(Federation::REMOTE, $requests[0][1]);
        self::assertIsArray($requests[0][2]);
        self::assertContains('Accept: application/activity+json, application/ld+json; profile="https://www.w3.org/ns/activitystreams"', $requests[0][2]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function mediaTypes(): iterable
    {
        yield 'ActivityStreams' => ['application/activity+json'];
        yield 'JSON-LD' => ['application/ld+json; profile="https://www.w3.org/ns/activitystreams"'];
        yield 'JSON' => ['application/json'];
    }

    #[DataProvider('mediaTypes')]
    public function testTheMediaTypesOfActivityPubAreRead(string $type): void
    {
        $actor = new SafeHttpRemoteActors(Federation::client([Federation::json(Federation::remoteDocument(), type: $type)]))->fetch(Address::of(Federation::REMOTE));

        self::assertSame(Federation::REMOTE, $actor->id->value);
    }

    public function testAnHtmlPageIsNotRead(): void
    {
        $this->expectException(RemoteUnreachable::class);
        $this->expectExceptionMessageIsOrContains('answered 200');

        new SafeHttpRemoteActors(Federation::client([Federation::json(Federation::remoteDocument(), type: 'text/html')]))->fetch(Address::of(Federation::REMOTE));
    }

    public function testADocumentOfAnotherActorIsRefused(): void
    {
        $this->expectException(InvalidDocument::class);

        new SafeHttpRemoteActors(Federation::client([Federation::json(Federation::remoteDocument())]))->fetch(Address::of('https://remote.example/users/eve'));
    }

    public function testAnAnswerOtherThan200IsRefused(): void
    {
        $this->expectException(RemoteUnreachable::class);
        $this->expectExceptionMessageIsOrContains('The server at "'.Federation::REMOTE.'" answered 410.');

        new SafeHttpRemoteActors(Federation::client([Federation::json([], 410)]))->fetch(Address::of(Federation::REMOTE));
    }

    public function testATruncatedDocumentIsRefused(): void
    {
        $this->expectException(RemoteUnreachable::class);
        $this->expectExceptionMessageIsOrContains('answered 200');

        $body = json_encode([...Federation::remoteDocument(), 'summary' => str_repeat('a', 2_000_000)], \JSON_THROW_ON_ERROR);
        new SafeHttpRemoteActors(Federation::client([new MockResponse($body, ['response_headers' => ['Content-Type' => 'application/activity+json']])]))->fetch(Address::of(Federation::REMOTE));
    }

    public function testAPrivateAddressIsNeverRead(): void
    {
        $this->expectException(RemoteUnreachable::class);
        $this->expectExceptionMessageIsOrContains('The server at "https://private.example/users/bob" did not answer as expected.');

        new SafeHttpRemoteActors(Federation::client([Federation::json(Federation::remoteDocument())]))->fetch(Address::of('https://private.example/users/bob'));
    }

    public function testADeliveryIsPosted(): void
    {
        $requests = [];
        $client = Federation::client(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['headers'], $options['body']];

            return new MockResponse('', ['http_code' => 202]);
        });

        self::assertSame(202, new SafeHttpTransport($client)->post(Address::of('https://remote.example/inbox'), ['Content-Type' => 'application/activity+json'], '{}'));
        self::assertSame('POST', $requests[0][0]);
        self::assertSame('https://remote.example/inbox', $requests[0][1]);
        self::assertIsArray($requests[0][2]);
        self::assertContains('Content-Type: application/activity+json', $requests[0][2]);
        self::assertSame('{}', $requests[0][3]);
    }

    public function testADeliveryToAPrivateAddressIsRefused(): void
    {
        $this->expectException(RemoteUnreachable::class);
        $this->expectExceptionMessageIsOrContains('The server at "https://private.example/inbox" did not answer as expected.');

        new SafeHttpTransport(Federation::client([]))->post(Address::of('https://private.example/inbox'), [], '{}');
    }
}
