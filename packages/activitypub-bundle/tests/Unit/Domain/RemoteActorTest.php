<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Domain;

use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RemoteActor::class)]
#[CoversClass(Follower::class)]
#[CoversClass(InvalidDocument::class)]
final class RemoteActorTest extends TestCase
{
    public function testAnActorIsReadFromItsDocument(): void
    {
        [, $public] = Federation::keys(Federation::REMOTE);
        $actor = RemoteActor::fromDocument(Federation::remoteDocument(), Federation::REMOTE.'#main-key');

        self::assertSame(Federation::REMOTE, $actor->id->value);
        self::assertSame(ActorType::Person, $actor->type);
        self::assertSame(Federation::REMOTE.'/inbox', $actor->inbox->value);
        self::assertSame('https://remote.example/inbox', $actor->sharedInbox?->value);
        self::assertSame('https://remote.example/inbox', $actor->deliveryInbox()->value);
        self::assertSame(Federation::REMOTE.'#main-key', $actor->publicKey?->id->value);
        self::assertSame(Federation::REMOTE, $actor->publicKey->owner->value);
        self::assertSame($public, $actor->publicKey->pem);
    }

    public function testWithoutASharedInboxItsOwnInboxIsUsed(): void
    {
        $actor = Federation::remote(sharedInbox: false);

        self::assertNull($actor->sharedInbox);
        self::assertSame(Federation::REMOTE.'/inbox', $actor->deliveryInbox()->value);
    }

    public function testAnActorMayHaveNoKey(): void
    {
        $document = Federation::remoteDocument();
        unset($document['publicKey']);

        self::assertNull(RemoteActor::fromDocument($document, Federation::REMOTE)->publicKey);
    }

    public function testEndpointsThatAreNotAnObjectAreIgnored(): void
    {
        $document = Federation::remoteDocument();
        $document['endpoints'] = 'https://remote.example/inbox';

        self::assertNull(RemoteActor::fromDocument($document, Federation::REMOTE)->sharedInbox);
    }

    public function testADocumentMustNameTheAddressItWasReadAt(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('The document read at "https://other.example/users/bob" names itself "'.Federation::REMOTE.'".');

        RemoteActor::fromDocument(Federation::remoteDocument(), 'https://other.example/users/bob');
    }

    public function testADocumentMustBeAnActor(): void
    {
        $document = Federation::remoteDocument();
        $document['type'] = 'Note';

        $this->expectExceptionMessageIsOrContains('The document has no valid "type".');

        RemoteActor::fromDocument($document, Federation::REMOTE);
    }

    public function testADocumentMustHaveAType(): void
    {
        $document = Federation::remoteDocument();
        $document['type'] = ['Person'];

        $this->expectExceptionMessageIsOrContains('The document has no valid "type".');

        RemoteActor::fromDocument($document, Federation::REMOTE);
    }

    public function testAKeyMustBelongToTheActor(): void
    {
        $document = Federation::remoteDocument();
        $document['publicKey'] = [...Federation::remoteSigner()->actor->publicKey->toJsonLd(), 'owner' => 'https://remote.example/users/eve'];

        $this->expectExceptionMessageIsOrContains('The public key "'.Federation::REMOTE.'#main-key" is not a PEM public key.');

        RemoteActor::fromDocument($document, Federation::REMOTE);
    }

    public function testAKeyMustHaveItsPem(): void
    {
        $document = Federation::remoteDocument();
        $document['publicKey'] = ['id' => Federation::REMOTE.'#main-key', 'owner' => Federation::REMOTE];

        $this->expectExceptionMessageIsOrContains('The public key "'.Federation::REMOTE.'#main-key" is not a PEM public key.');

        RemoteActor::fromDocument($document, Federation::REMOTE);
    }

    public function testAFollowerKeepsTheInboxesOfTheActor(): void
    {
        $follower = Follower::of(Federation::remote());

        self::assertSame(Federation::REMOTE, $follower->actor->value);
        self::assertSame(Federation::REMOTE.'/inbox', $follower->inbox->value);
        self::assertSame('https://remote.example/inbox', $follower->deliveryInbox()->value);
        self::assertSame(Federation::REMOTE.'/inbox', Follower::of(Federation::remote(sharedInbox: false))->deliveryInbox()->value);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, mixed, ?string, ?string}>
     */
    public static function ends(): iterable
    {
        $id = Federation::REMOTE.'#main-key';
        $early = '2026-12-01T00:00:00Z';
        $late = '2026-12-02T00:00:00Z';

        yield 'none' => [[], null, null, null];
        yield 'on the key' => [['expires' => $early, 'revoked' => $late], null, $early, $late];
        yield 'on its twin' => [[], [['id' => $id, 'expires' => $early, 'revoked' => $late]], $early, $late];
        yield 'on its twin alone' => [[], ['id' => $id, 'expires' => $early], $early, null];
        yield 'the twin earlier' => [['expires' => $late], ['id' => $id, 'expires' => $early], $early, null];
        yield 'the key earlier' => [['revoked' => $early], ['id' => $id, 'revoked' => $late], null, $early];
        yield 'on another key' => [[], [['id' => $id.'2', 'expires' => $early], 'text', ['expires' => $early]], null, null];
        yield 'methods that are text' => [[], $id, null, null];
    }

    /**
     * @param array<string, mixed> $key
     */
    #[DataProvider('ends')]
    public function testTheEndOfAKey(array $key, mixed $methods, ?string $expires, ?string $revoked): void
    {
        $document = Federation::remoteDocument();
        self::assertIsArray($document['publicKey']);
        $document['publicKey'] += $key;
        $document['assertionMethod'] = $methods;
        $read = RemoteActor::fromDocument($document, Federation::REMOTE)->publicKey;

        self::assertSame([$expires, $revoked], [$read?->expires?->format('Y-m-d\\TH:i:sp'), $read?->revoked?->format('Y-m-d\\TH:i:sp')]);
    }

    public function testAnEndNobodyCanReadRefusesTheActor(): void
    {
        $document = Federation::remoteDocument();
        $document['assertionMethod'] = ['id' => Federation::REMOTE.'#main-key', 'expires' => 'soon'];

        $this->expectExceptionObject(InvalidDocument::notADate('expires'));

        RemoteActor::fromDocument($document, Federation::REMOTE);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignInboxes(): iterable
    {
        yield 'another server' => ['https://other.example/inbox'];
        yield 'a subdomain' => ['https://in.remote.example/inbox'];
        yield 'another port' => ['https://remote.example:8443/inbox'];
    }

    #[DataProvider('foreignInboxes')]
    public function testAnInboxOnAnotherServerIsRefused(string $inbox): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('The inbox of "'.Federation::REMOTE.'" is on another server, at "'.$inbox.'".');

        RemoteActor::fromDocument(['inbox' => $inbox] + Federation::remoteDocument(), Federation::REMOTE);
    }

    #[DataProvider('foreignInboxes')]
    public function testASharedInboxOnAnotherServerIsLeftForTheInboxOfTheActor(string $inbox): void
    {
        $actor = RemoteActor::fromDocument(['endpoints' => ['sharedInbox' => $inbox]] + Federation::remoteDocument(), Federation::REMOTE);

        self::assertNull($actor->sharedInbox);
        self::assertSame(Federation::REMOTE.'/inbox', $actor->deliveryInbox()->value);
    }
}
