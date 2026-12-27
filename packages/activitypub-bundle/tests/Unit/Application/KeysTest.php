<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Closure;
use LogicException;
use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\Keys\KeyRing;
use Phil\ActivitypubBundle\Application\Keys\KeyRotation;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\Contract\ActorKeyStore;
use Phil\ActivitypubBundle\Domain\Exception\ActorNotFound;
use Phil\ActivitypubBundle\Domain\Exception\UnreadableKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Infrastructure\Console\RotateKeyCommand;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ActorKey::class)]
#[CoversClass(ActorNotFound::class)]
#[CoversClass(KeyRing::class)]
#[CoversClass(KeyRotation::class)]
#[CoversClass(RotateKeyCommand::class)]
final class KeysTest extends TestCase
{
    private Site $site;

    private Address $alice;

    protected function setUp(): void
    {
        $this->site = new Site();
        $this->alice = Address::of(Federation::LOCAL);
    }

    public function testTheFirstKeyIsMadeOnceAndSigns(): void
    {
        $key = $this->site->keys->current($this->alice);

        self::assertSame([1, 'main-key', Federation::LOCAL.'#main-key'], [$key->number, $key->fragment(), $key->id()->value]);
        self::assertSame($key, $this->site->keys->current($this->alice));
        self::assertTrue(openssl_sign('text', $signature, $key->privatePem));
        self::assertIsString($signature);
        self::assertSame(1, openssl_verify('text', $signature, $key->publicPem));
        self::assertSame(256, \strlen($signature));
    }

    public function testARotationReplacesTheKey(): void
    {
        $old = $this->site->keys->current($this->alice);
        $new = $this->site->keys->rotate($this->alice);

        self::assertSame([2, 'key-2'], [$new->number, $new->fragment()]);
        self::assertNotSame($old->publicPem, $new->publicPem);
        self::assertSame($new, $this->site->keys->current($this->alice));
        self::assertTrue($this->site->stores->keys->add($old));
        self::assertSame(1, $this->site->keys->rotate(Address::of('https://example.com/actors/carol'))->number);
    }

    public function testTheKeyOfAnotherProcessWins(): void
    {
        $theirs = new ActorKey($this->alice, 1, 'public', 'private');
        $store = self::createStub(ActorKeyStore::class);
        $store->method('add')->willReturn(false);
        $store->method('current')->willReturn(null, $theirs);

        self::assertSame($theirs, new KeyRing($store)->current($this->alice));
    }

    public function testAKeyErasedMeanwhileIsStillGiven(): void
    {
        $store = self::createStub(ActorKeyStore::class);
        $store->method('add')->willReturn(false);
        $store->method('current')->willReturn(null);

        self::assertSame(1, new KeyRing($store)->current($this->alice)->number);
    }

    public function testTheFollowersLearnTheNewKey(): void
    {
        $this->site->followedBy(Federation::REMOTE);
        $key = $this->rotation($this->fromTheRing())->rotate('alice');

        self::assertSame(2, $key->number);
        self::assertSame(['https://remote.example/inbox'], $this->site->inboxes());
        $update = $this->site->lastActivity();
        self::assertMatchesRegularExpression('~^'.preg_quote(Federation::LOCAL, '~').'#updates/[0-9a-f]{32}$~', \is_string($update['id'] ?? null) ? $update['id'] : '');
        self::assertSame(['Update', Federation::LOCAL, [Activity::PUBLIC]], [$update['type'] ?? null, $update['actor'] ?? null, $update['to'] ?? null]);
        self::assertIsArray($update['object'] ?? null);
        self::assertSame(['id' => Federation::LOCAL.'#key-2', 'owner' => Federation::LOCAL, 'publicKeyPem' => $key->publicPem], $update['object']['publicKey'] ?? null);
    }

    public function testAnActorThatKeepsItsOwnKeyIsNotRotated(): void
    {
        try {
            $this->rotation(new Actors(Site::actor()))->rotate('alice');
            self::fail('The key of the application was rotated.');
        } catch (LogicException $logicException) {
            self::assertSame('The actor "alice" does not take its key from the KeyRing.', $logicException->getMessage());
        }

        self::assertSame(1, $this->site->keys->current($this->alice)->number);
    }

    public function testAnApplicationThatKeepsTheOldKeyIsTold(): void
    {
        $first = $this->fromTheRing()->byUsername('alice');
        $this->assertInstanceOf(LocalActor::class, $first);

        $this->expectExceptionObject(new LogicException('LocalActors still returns the old key of "alice": it must read the KeyRing each time.'));

        $this->rotation(new Actors($first))->rotate('alice');
    }

    public function testTheCommandSaysWhatTheActorSignsWith(): void
    {
        $tester = $this->command($this->fromTheRing());

        self::assertSame(Command::SUCCESS, $tester->execute(['username' => 'alice']));
        self::assertStringContainsString('The actor "alice" now signs with', $tester->getDisplay());
        self::assertStringContainsString('#key-2', $tester->getDisplay());
    }

    public function testTheCommandFailsWithItsReason(): void
    {
        $tester = $this->command($this->fromTheRing());

        self::assertSame(Command::FAILURE, $tester->execute(['username' => 'bob']));
        self::assertStringContainsString('No actor goes by "bob".', $tester->getDisplay());

        $tester = $this->command(new Actors(Site::actor()));

        self::assertSame(Command::FAILURE, $tester->execute(['username' => 'alice']));
        self::assertStringContainsString('does not take its key from the KeyRing', $tester->getDisplay());
    }

    public function testAKeyThatDoesNotOpenIsSaidByTheCommand(): void
    {
        $actors = self::createStub(LocalActors::class);
        $actors->method('byUsername')->willThrowException(UnreadableKey::sealed('k'));
        $tester = $this->command($actors);

        self::assertSame(Command::FAILURE, $tester->execute(['username' => 'alice']));
        self::assertStringContainsString('The private key "k" does not open', $tester->getDisplay());
    }

    private function command(LocalActors $actors): CommandTester
    {
        $application = new Application();
        $application->addCommand(new RotateKeyCommand($this->rotation($actors)));

        return new CommandTester($application->find('phil:activitypub:rotate-key'));
    }

    private function rotation(LocalActors $actors): KeyRotation
    {
        return new KeyRotation($this->site->keys, $actors, $this->site->outbox);
    }

    /**
     * An application that reads the KeyRing each time, as its documentation asks.
     */
    private function fromTheRing(): LocalActors
    {
        $actor = function (): LocalActor {
            $key = $this->site->keys->current($this->alice);

            return new LocalActor(Actor::at($this->alice, ActorType::Person, 'alice', 'Alice', $key->publicPem, keyFragment: $key->fragment()), $key->privatePem);
        };

        return new readonly class($actor) implements LocalActors {
            /**
             * @param Closure(): LocalActor $actor
             */
            public function __construct(
                private Closure $actor,
            ) {
            }

            public function byUsername(string $username): ?LocalActor
            {
                return 'alice' === $username ? ($this->actor)() : null;
            }

            public function byId(Address $id): ?LocalActor
            {
                return Federation::LOCAL === $id->value ? ($this->actor)() : null;
            }
        };
    }
}
