<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Contract\ChallengeStore;
use Phil\WebauthnStepUp\Contract\ConfirmationStore;
use Phil\WebauthnStepUp\Memory\InMemoryStore;
use Phil\WebauthnStepUp\Symfony\SessionStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[CoversClass(InMemoryStore::class)]
#[CoversClass(SessionStore::class)]
#[CoversClass(Confirmation::class)]
final class StoresTest extends TestCase
{
    private static ?SessionInterface $session = null;

    /**
     * @return iterable<string, array{callable(): (ChallengeStore&ConfirmationStore)}>
     */
    public static function stores(): iterable
    {
        yield 'memory' => [static fn (): InMemoryStore => new InMemoryStore()];
        yield 'session' => [static fn (): SessionStore => new SessionStore(self::requests())];
    }

    /**
     * @param callable(): (ChallengeStore&ConfirmationStore) $make
     */
    #[DataProvider('stores')]
    public function testAChallengeIsTakenOnce(callable $make): void
    {
        $store = $make();
        $store->put('a', 'one');
        $store->put('a', 'two');

        self::assertSame('two', $store->take('a'));
        self::assertNull($store->take('a'));
        self::assertNull($store->take('b'));
    }

    /**
     * @param callable(): (ChallengeStore&ConfirmationStore) $make
     */
    #[DataProvider('stores')]
    public function testTheOldestChallengesAreForgottenFirst(callable $make): void
    {
        $store = $make();

        for ($i = 0; $i <= 32; ++$i) {
            $store->put('k'.$i, 'v'.$i);
        }

        $store->put('k1', 'again');
        $store->put('k33', 'v33');

        self::assertNull($store->take('k0'));
        self::assertNull($store->take('k2'));
        self::assertSame('again', $store->take('k1'));
        self::assertSame('v3', $store->take('k3'));
        self::assertSame('v33', $store->take('k33'));
    }

    /**
     * @param callable(): (ChallengeStore&ConfirmationStore) $make
     */
    #[DataProvider('stores')]
    public function testAConfirmationIsKeptByPersonAndAction(callable $make): void
    {
        $store = $make();
        $confirmation = new Confirmation("ada\x00", 'digest', 1000, "id\xFF", true);
        $store->save(new Confirmation("ada\x00", 'digest', 900, 'old', false));
        $store->save($confirmation);
        $store->save(new Confirmation('bob', 'digest', 1000, 'id', false));

        self::assertEquals($confirmation, $store->find("ada\x00", 'digest'));
        self::assertNull($store->find('ada', "\x00digest"));
        self::assertNull($store->find("ada\x00", 'other'));

        self::assertEquals($confirmation, $store->consume("ada\x00", 'digest'));
        self::assertNull($store->consume("ada\x00", 'digest'));
        self::assertNull($store->find("ada\x00", 'digest'));
        self::assertNotNull($store->find('bob', 'digest'));
    }

    public function testTheSessionKeepsTheLast32Confirmations(): void
    {
        $store = new SessionStore(self::requests());

        for ($i = 0; $i <= 32; ++$i) {
            $store->save(new Confirmation('ada', 'd'.$i, $i, 'id', false));
        }

        $store->save(new Confirmation('ada', 'd1', 99, 'id', false));
        $store->save(new Confirmation('ada', 'd33', 33, 'id', false));

        self::assertNull($store->find('ada', 'd0'));
        self::assertNull($store->find('ada', 'd2'));
        self::assertSame(99, $store->find('ada', 'd1')?->confirmedAt);
        self::assertSame(3, $store->find('ada', 'd3')?->confirmedAt);
        self::assertCount(32, (array) self::$session?->get('_phil_webauthn_step_up.confirmations'));
    }

    public function testTheSessionHoldsNoActionNorPersonInItsKeys(): void
    {
        $store = new SessionStore(self::requests());
        $store->save(new Confirmation('ada', 'digest', 1, 'id', false));
        $store->put('challenge-key', 'value');

        self::assertSame([hash('sha256', '3:adadigest')], array_keys((array) self::$session?->get('_phil_webauthn_step_up.confirmations')));
        self::assertSame(['challenge-key' => 'value'], self::$session?->get('_phil_webauthn_step_up.challenges'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function damagedEntries(): iterable
    {
        $good = ['ada', 'digest', 1, 'id', false];

        yield 'not a list' => ['x'];
        yield 'a user that is not text' => [[1] + $good];
        yield 'a digest that is not text' => [[1 => 1] + $good];
        yield 'a time that is text' => [[2 => '1'] + $good];
        yield 'an identifier that is not text' => [[3 => 1] + $good];
        yield 'a flag that is not a boolean' => [[4 => 0] + $good];
        yield 'a member missing' => [\array_slice($good, 0, 4)];
    }

    #[DataProvider('damagedEntries')]
    public function testADamagedSessionEntryIsNoConfirmation(mixed $entry): void
    {
        $store = new SessionStore(self::requests());
        self::$session?->set('_phil_webauthn_step_up.confirmations', [hash('sha256', '3:adadigest') => $entry]);
        self::$session?->set('_phil_webauthn_step_up.challenges', ['key' => 42]);

        self::assertNull($store->find('ada', 'digest'));
        self::assertNull($store->take('key'));
    }

    public function testADamagedSessionListIsStartedAgain(): void
    {
        $store = new SessionStore(self::requests());
        self::$session?->set('_phil_webauthn_step_up.challenges', 'damaged');
        $store->put('a', 'b');

        self::assertSame(['a' => 'b'], self::$session?->get('_phil_webauthn_step_up.challenges'));
    }

    private static function requests(): RequestStack
    {
        self::$session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession(self::$session);

        return new RequestStack([$request]);
    }
}
