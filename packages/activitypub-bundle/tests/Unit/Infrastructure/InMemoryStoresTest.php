<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Phil\ActivitypubBundle\Domain\SignatureVersion;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Following;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Domain\ValueObject\ServerFailure;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryActorKeyStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowerStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowingStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowRequestStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryObjectStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySeenSignatureStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryServerFailureStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySignatureVersionStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Stores;
use Phil\ActivitypubBundle\Tests\Fixtures\StoresTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(ActorKey::class)]
#[CoversClass(InMemoryActorKeyStore::class)]
#[CoversClass(InMemoryFollowRequestStore::class)]
#[CoversClass(InMemoryFollowerStore::class)]
#[CoversClass(InMemoryFollowingStore::class)]
#[CoversClass(InMemoryObjectStore::class)]
#[CoversClass(InMemorySeenSignatureStore::class)]
#[CoversClass(InMemoryServerFailureStore::class)]
#[CoversClass(InMemorySignatureVersionStore::class)]
#[CoversClass(PublishedObject::class)]
final class InMemoryStoresTest extends StoresTestCase
{
    public function testAResetForgetsEverythingButTheKeys(): void
    {
        $stores = $this->stores();
        $alice = Address::of(Federation::LOCAL);
        $bob = self::follower('bob');
        $until = Federation::at('2026-12-07 12:10:00');
        $stores->requests->hold($alice, new FollowRequest($alice, $bob, Federation::at()));
        $stores->following->save(new Following($alice, $alice, $bob->actor, $bob->inbox));
        $stores->objects->save(new PublishedObject($alice, $alice, [], true, Federation::at()));
        $stores->failures->save('remote.example', new ServerFailure(Federation::at(), Federation::at()));
        $stores->versions->save('remote.example', SignatureVersion::Cavage);
        $stores->seen->remember('x', $until, Federation::at());
        $stores->keys->add(new ActorKey($alice, 1, 'public', 'private'));

        foreach (get_object_vars($stores) as $store) {
            if ($store instanceof ResetInterface) {
                $store->reset();
            }
        }

        self::assertSame([], $stores->requests->pending($alice, 10));
        self::assertSame([], $stores->following->followedBy($alice));
        self::assertSame(0, $stores->objects->countOf($alice));
        self::assertNull($stores->failures->find('remote.example'));
        self::assertNull($stores->versions->find('remote.example'));
        self::assertTrue($stores->seen->remember('x', $until, Federation::at()));
        self::assertInstanceOf(ActorKey::class, $stores->keys->current($alice));
    }

    protected function stores(): Stores
    {
        return Stores::inMemory();
    }
}
