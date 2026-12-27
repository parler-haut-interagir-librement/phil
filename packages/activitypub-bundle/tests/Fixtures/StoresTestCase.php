<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ActivitypubBundle\Domain\SignatureVersion;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Domain\ValueObject\Following;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Domain\ValueObject\ServerFailure;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the bundle does, wherever it keeps its data.
 */
abstract class StoresTestCase extends TestCase
{
    protected const string CAROL = 'https://example.com/actors/carol';

    abstract protected function stores(): Stores;

    public function testTheFollowersOfAnActor(): void
    {
        $store = $this->stores()->followers;
        [$alice, $carol] = [Address::of(Federation::LOCAL), Address::of(self::CAROL)];
        // The path of an address tells capitals apart, and may be as long as an address may be.
        $bob = self::follower('bob');
        $capital = self::follower('Bob', false);
        $long = self::follower(str_repeat('x', Address::MAX_LENGTH - 29));
        self::assertSame(Address::MAX_LENGTH, \strlen($long->actor->value));

        foreach ([$bob, $capital, $long] as $follower) {
            $store->add($alice, $follower);
        }

        $store->add($carol, $bob);

        self::assertSame(3, $store->countOf($alice));
        self::assertEqualsCanonicalizing([$bob, $capital, $long], $store->followersOf($alice));
        self::assertTrue($store->has($alice, $capital->actor));
        self::assertFalse($store->has($carol, $capital->actor));
        self::assertSame(0, $store->countOf($bob->actor));
        self::assertSame([], $store->followersOf($bob->actor));

        $moved = new Follower($bob->actor, Address::of('https://remote.example/users/bob/inbox-2'));
        $store->add($alice, $moved);
        self::assertSame(3, $store->countOf($alice));
        self::assertEqualsCanonicalizing([$moved, $capital, $long], $store->followersOf($alice));

        $store->remove($alice, $bob->actor);
        self::assertFalse($store->has($alice, $bob->actor));
        self::assertTrue($store->has($carol, $bob->actor));

        $store->add($carol, $capital);
        $store->removeFollower($capital->actor);
        self::assertEquals([$long], $store->followersOf($alice));
        self::assertEquals([$bob], $store->followersOf($carol));

        $store->removeAll($alice);
        self::assertSame([], $store->followersOf($alice));
        self::assertSame(1, $store->countOf($carol));
    }

    public function testTheFollowsToApprove(): void
    {
        $store = $this->stores()->requests;
        [$alice, $carol] = [Address::of(Federation::LOCAL), Address::of(self::CAROL)];
        $request = static fn (string $name, string $at, bool $shared = true): FollowRequest => new FollowRequest(Address::of('https://remote.example/follows/'.$name), self::follower($name, $shared), new DateTimeImmutable($at, new DateTimeZone('America/Toronto')));
        $store->hold($alice, $request('dan', '2026-12-07 07:00:02'));
        $store->hold($alice, $request('bob', '2026-12-07 07:00:01', false));
        $store->hold($alice, $request('eve', '2026-12-07 07:00:03'));
        $store->hold($carol, $request('bob', '2026-12-07 07:00:09'));

        self::assertSame(['bob', 'dan'], self::names($store->pending($alice, 2)));
        self::assertSame(['bob', 'dan', 'eve'], self::names($store->pending($alice, 100)));

        $found = $store->find($alice, self::follower('bob')->actor);
        self::assertInstanceOf(FollowRequest::class, $found);
        self::assertEquals(self::follower('bob', false), $found->follower);
        self::assertSame('https://remote.example/follows/bob', $found->follow->value);
        self::assertSame(Federation::at('2026-12-07 12:00:01')->getTimestamp(), $found->askedAt->getTimestamp());
        self::assertNull($store->find($alice, $alice));

        $store->hold($alice, $request('bob', '2026-12-07 07:00:04'));
        self::assertSame(['dan', 'eve', 'bob'], self::names($store->pending($alice, 100)));

        $store->remove($alice, self::follower('dan')->actor);
        self::assertSame(['eve', 'bob'], self::names($store->pending($alice, 100)));

        $store->removeFollower(self::follower('bob')->actor);
        self::assertSame(['eve'], self::names($store->pending($alice, 100)));
        self::assertSame([], $store->pending($carol, 100));

        $store->hold($carol, $request('eve', '2026-12-07 07:00:01'));
        $store->removeAll($alice);
        self::assertSame([], $store->pending($alice, 100));
        self::assertSame(['eve'], self::names($store->pending($carol, 100)));
    }

    public function testTheActorsFollowed(): void
    {
        $store = $this->stores()->following;
        [$alice, $carol] = [Address::of(Federation::LOCAL), Address::of(self::CAROL)];
        $following = static fn (Address $local, string $name): Following => new Following(Address::of($local->value.'#follows/'.$name), $local, self::follower($name)->actor, self::follower($name)->inbox);
        $bob = $following($alice, 'bob');
        $dan = $following($alice, 'dan');
        $store->save($bob);
        $store->save($dan);
        $store->save($following($carol, 'bob'));

        self::assertEquals($bob, $store->find($alice, $bob->remote));
        self::assertNull($store->find($carol, $dan->remote));
        self::assertEquals($dan, $store->byFollow($dan->follow));
        self::assertNull($store->byFollow($alice));
        self::assertEqualsCanonicalizing([$bob, $dan], $store->followedBy($alice));
        self::assertSame([], $store->followedBy($bob->remote));

        $store->save($bob->accept());
        self::assertTrue($store->find($alice, $bob->remote)?->accepted);
        self::assertFalse($store->find($carol, $bob->remote)?->accepted);
        self::assertCount(2, $store->followedBy($alice));

        $store->remove($alice, $bob->remote);
        self::assertEquals([$dan], $store->followedBy($alice));
        self::assertCount(1, $store->followedBy($carol));

        $store->save($bob);
        $store->removeRemote($bob->remote);
        self::assertEquals([$dan], $store->followedBy($alice));
        self::assertSame([], $store->followedBy($carol));

        $store->save($following($carol, 'dan'));
        $store->removeAll($alice);
        self::assertSame([], $store->followedBy($alice));
        self::assertCount(1, $store->followedBy($carol));
    }

    public function testTheTextsPublished(): void
    {
        $store = $this->stores()->objects;
        [$alice, $carol] = [Address::of(Federation::LOCAL), Address::of(self::CAROL)];
        $object = static fn (Address $actor, string $key, string $at, bool $public = true): PublishedObject => new PublishedObject(Address::of($actor->value.'/objects/'.$key), $actor, ['content' => '<p>é😀 "/"</p>', 'to' => ['x'], 'key' => $key], $public, new DateTimeImmutable($at, new DateTimeZone('America/Toronto')));
        $first = $object($alice, 'first', '2026-12-07 07:00:01');
        $store->save($object($alice, 'third', '2026-12-07 07:00:03'));
        $store->save($first);
        $store->save($object($alice, 'second', '2026-12-07 07:00:02'));
        $store->save($object($alice, 'private', '2026-12-07 07:00:04', false));
        $store->save($object($carol, 'hers', '2026-12-07 07:00:05'));

        self::assertSame(3, $store->countOf($alice));
        self::assertSame(['third', 'second'], self::keys($store->page($alice, 0, 2)));
        self::assertSame(['first'], self::keys($store->page($alice, 2, 2)));
        self::assertSame([], $store->page($alice, 3, 2));
        self::assertNull($store->find($alice));

        $found = $store->find($first->id);
        self::assertInstanceOf(PublishedObject::class, $found);
        self::assertSame($first->document, $found->document);
        self::assertTrue($found->actor->equals($alice));
        self::assertTrue($found->public);
        self::assertFalse($found->isDeleted());
        self::assertSame(Federation::at('2026-12-07 12:00:01')->getTimestamp(), $found->publishedAt->getTimestamp());
        self::assertFalse($store->find(Address::of($alice->value.'/objects/private'))?->public);

        $store->save($first->delete(Federation::at('2026-12-08 00:00:00')));
        self::assertSame(['third', 'second'], self::keys($store->page($alice, 0, 20)));
        self::assertSame(2, $store->countOf($alice));
        $deleted = $store->find($first->id);
        self::assertSame(Federation::at('2026-12-08 00:00:00')->getTimestamp(), $deleted?->deletedAt?->getTimestamp());
        self::assertSame([], $deleted->document);

        $store->removeAll($alice);
        self::assertNull($store->find($first->id));
        self::assertSame(0, $store->countOf($alice));
        self::assertSame(1, $store->countOf($carol));
    }

    public function testTheTextsOfOneSecondKeepOneOrder(): void
    {
        $store = $this->stores()->objects;
        $alice = Address::of(Federation::LOCAL);

        foreach (['a', 'b', 'c', 'd'] as $key) {
            $store->save(new PublishedObject(Address::of($alice->value.'/objects/'.$key), $alice, ['key' => $key], true, Federation::at()));
        }

        $all = self::keys($store->page($alice, 0, 4));
        self::assertSame($all, [...self::keys($store->page($alice, 0, 2)), ...self::keys($store->page($alice, 2, 2))]);
        self::assertEqualsCanonicalizing(['a', 'b', 'c', 'd'], $all);
    }

    public function testTheSilentServers(): void
    {
        $store = $this->stores()->failures;
        $failure = new ServerFailure(Federation::at('2026-12-01 00:00:00'), Federation::at());
        $store->save('remote.example', new ServerFailure(Federation::at('2026-12-01 00:00:00'), Federation::at('2026-12-02 00:00:00')));
        $store->save('remote.example', $failure);
        $store->save('other.example', $failure);

        $found = $store->find('remote.example');
        self::assertSame($failure->since->getTimestamp(), $found?->since->getTimestamp());
        self::assertSame($failure->lastTry->getTimestamp(), $found?->lastTry->getTimestamp());

        $store->remove('remote.example');
        self::assertNull($store->find('remote.example'));
        self::assertInstanceOf(ServerFailure::class, $store->find('other.example'));
    }

    public function testTheKeysOfTheActors(): void
    {
        $store = $this->stores()->keys;
        [$alice, $carol] = [Address::of(Federation::LOCAL), Address::of(self::CAROL)];
        $second = new ActorKey($alice, 2, 'public 2', 'private 2');
        self::assertNull($store->current($alice));
        self::assertTrue($store->add($second));
        self::assertTrue($store->add(new ActorKey($alice, 1, 'public 1', 'private 1')));
        self::assertTrue($store->add(new ActorKey($carol, 1, 'public c', 'private c')));
        self::assertFalse($store->add(new ActorKey($alice, 2, 'public', 'private')));
        self::assertEquals($second, $store->current($alice));

        $store->removeBefore($alice, 2);
        self::assertEquals($second, $store->current($alice));
        self::assertTrue($store->add(new ActorKey($alice, 1, 'public 1', 'private 1')));

        $store->removeAll($alice);
        self::assertNull($store->current($alice));
        self::assertSame('private c', $store->current($carol)?->privatePem);
    }

    public function testTheGenerationOfSignaturesOfAServer(): void
    {
        $store = $this->stores()->versions;
        self::assertNull($store->find('remote.example'));

        $store->save('remote.example', SignatureVersion::Cavage);
        $store->save('other.example', SignatureVersion::Rfc9421);
        self::assertSame(SignatureVersion::Cavage, $store->find('remote.example'));

        $store->save('remote.example', SignatureVersion::Rfc9421);
        self::assertSame(SignatureVersion::Rfc9421, $store->find('remote.example'));
    }

    public function testASignatureIsSeenOnceWhileItsDateHolds(): void
    {
        $store = $this->stores()->seen;
        $until = Federation::at('2026-12-07 12:10:00');
        [$one, $two] = [hash('sha256', '1'), hash('sha256', '2')];

        self::assertTrue($store->remember($one, $until, Federation::at()));
        self::assertTrue($store->remember($two, Federation::at('2026-12-07 13:00:00'), Federation::at()));
        self::assertFalse($store->remember($one, $until, Federation::at()));
        self::assertFalse($store->remember($one, $until, $until));
        self::assertTrue($store->remember($one, Federation::at('2026-12-07 13:00:00'), Federation::at('2026-12-07 12:10:01')));
        self::assertFalse($store->remember($two, $until, Federation::at('2026-12-07 12:10:01')));
    }

    protected static function follower(string $name, bool $shared = true): Follower
    {
        $actor = Address::of('https://remote.example/users/'.$name);

        return new Follower($actor, Address::of('https://remote.example/inbox/'.substr($name, 0, 9)), $shared ? Address::of('https://remote.example/inbox') : null);
    }

    /**
     * @param list<FollowRequest> $requests
     *
     * @return list<string>
     */
    private static function names(array $requests): array
    {
        return array_map(static fn (FollowRequest $request): string => basename($request->follower->actor->value), $requests);
    }

    /**
     * @param list<PublishedObject> $objects
     *
     * @return list<mixed>
     */
    private static function keys(array $objects): array
    {
        return array_map(static fn (PublishedObject $object): mixed => $object->document['key'] ?? null, $objects);
    }
}
