<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Domain;

use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublicKey;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Actor::class)]
#[CoversClass(PublicKey::class)]
final class ActorTest extends TestCase
{
    public function testAnActorLaysItsEndpointsUnderItsAddress(): void
    {
        [, $public] = Federation::keys(Federation::LOCAL);
        $actor = Actor::at(Address::of(Federation::LOCAL), ActorType::Group, 'jdr', 'Jeux de rôle', $public, Address::of('https://example.com/inbox'));

        self::assertSame([
            '@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
            'id' => Federation::LOCAL,
            'type' => 'Group',
            'preferredUsername' => 'jdr',
            'name' => 'Jeux de rôle',
            'inbox' => Federation::LOCAL.'/inbox',
            'outbox' => Federation::LOCAL.'/outbox',
            'followers' => Federation::LOCAL.'/followers',
            'publicKey' => ['id' => Federation::LOCAL.'#main-key', 'owner' => Federation::LOCAL, 'publicKeyPem' => $public],
            'endpoints' => ['sharedInbox' => 'https://example.com/inbox'],
        ], $actor->toJsonLd());
    }

    public function testTheOptionalPropertiesAreWrittenWhenGiven(): void
    {
        [, $public] = Federation::keys(Federation::LOCAL);
        $id = Address::of(Federation::LOCAL);
        $actor = new Actor($id, ActorType::Person, 'alice', 'Alice', $id, $id, $id, PublicKey::of($id, $id, $public), summary: 'Bonjour', url: Address::of('https://example.com/@alice'));
        $document = $actor->toJsonLd();

        self::assertSame('Bonjour', $document['summary']);
        self::assertSame('https://example.com/@alice', $document['url']);
        self::assertArrayNotHasKey('endpoints', $document);
    }

    public function testTheOptionalPropertiesAreLeftOutOtherwise(): void
    {
        $document = Federation::local()->actor->toJsonLd();

        self::assertArrayNotHasKey('summary', $document);
        self::assertArrayNotHasKey('url', $document);
        self::assertArrayNotHasKey('endpoints', $document);
    }

    public function testAPublicKeyMustBeAKey(): void
    {
        $id = Address::of(Federation::LOCAL.'#main-key');

        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('The public key "'.Federation::LOCAL.'#main-key" is not a PEM public key.');

        PublicKey::of($id, Address::of(Federation::LOCAL), 'not a key');
    }

    public function testAPublicKeyGivesItsOpenSslKey(): void
    {
        [, $public] = Federation::keys(Federation::LOCAL);
        $details = openssl_pkey_get_details(Federation::local()->actor->publicKey->key());

        self::assertIsArray($details);
        self::assertSame($public, $details['key']);
    }

    public function testAnActorAcceptsItsFollowersUnlessItSaysOtherwise(): void
    {
        $alice = Federation::local()->actor;
        self::assertFalse($alice->manuallyApprovesFollowers);
        self::assertFalse(new Actor($alice->id, $alice->type, 'alice', 'Alice', $alice->inbox, $alice->outbox, $alice->followers, $alice->publicKey)->manuallyApprovesFollowers);
        self::assertTrue(Site::actor(approves: true)->actor->manuallyApprovesFollowers);
    }
}
