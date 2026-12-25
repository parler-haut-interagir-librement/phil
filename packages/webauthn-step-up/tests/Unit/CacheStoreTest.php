<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use LogicException;
use Override;
use Phil\WebauthnStepUp\Cache\CacheStore;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\Symfony\SessionScope;
use Phil\WebauthnStepUp\Tests\Support\FixedScope;
use Phil\WebauthnStepUp\Tests\Support\UndeletablePool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[CoversClass(CacheStore::class)]
#[CoversClass(Confirmation::class)]
#[CoversClass(SessionScope::class)]
final class CacheStoreTest extends TestCase
{
    private MockClock $clock;

    private ArrayAdapter $pool;

    private CacheStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-16 12:00:00');
        $this->pool = new ArrayAdapter(clock: $this->clock);
        $this->store = new CacheStore($this->pool, new FixedScope('s1'));
    }

    public function testAChallengeIsTakenOnce(): void
    {
        $this->store->put('a', 'one');
        $this->store->put('a', 'two');

        self::assertSame('two', $this->store->take('a'));
        self::assertNull($this->store->take('a'));
        self::assertNull($this->store->take('b'));
    }

    public function testAConfirmationIsKeptByPersonAndAction(): void
    {
        $confirmation = new Confirmation("ada\x00", 'digest', 1000, "id\xFF", true);
        $this->store->save(new Confirmation("ada\x00", 'digest', 900, 'old', false));
        $this->store->save($confirmation);
        $this->store->save(new Confirmation('bob', 'digest', 1000, 'id', false));

        self::assertEquals($confirmation, $this->store->find("ada\x00", 'digest'));
        self::assertNull($this->store->find('ada', "\x00digest"));
        self::assertNull($this->store->find("ada\x00", 'other'));

        self::assertEquals($confirmation, $this->store->consume("ada\x00", 'digest'));
        self::assertNull($this->store->consume("ada\x00", 'digest'));
        self::assertNull($this->store->find("ada\x00", 'digest'));
        self::assertNotNull($this->store->find('bob', 'digest'));
    }

    public function testAChallengeAndAConfirmationUnderTheSameNameStayApart(): void
    {
        $this->store->put('3:adadigest', 'challenge');
        $this->store->save(new Confirmation('ada', 'digest', 1, 'id', false));

        self::assertSame('challenge', $this->store->take('3:adadigest'));
        self::assertNotNull($this->store->find('ada', 'digest'));
    }

    public function testTheKeysAreDigestsEveryPoolAccepts(): void
    {
        $this->store->put('challenge-key', 'value');
        $this->store->save(new Confirmation("ada\x00{}()/\\@:", "\xFF", 1, 'id', false));

        $keys = array_keys($this->pool->getValues());

        self::assertSame([
            'step_up.'.hash('sha224', 'challenge:2:s1challenge-key'),
            'step_up.'.hash('sha224', "confirmation:2:s112:ada\x00{}()/\\@:\xFF"),
        ], $keys);

        foreach ($keys as $key) {
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_.]{1,64}$/D', $key);
        }
    }

    public function testEachScopeKeepsItsOwn(): void
    {
        $other = new CacheStore($this->pool, new FixedScope('s2'));
        $this->store->put('a', 'one');
        $this->store->save(new Confirmation('ada', 'digest', 1, 'id', false));

        self::assertNull($other->take('a'));
        self::assertNull($other->find('ada', 'digest'));
        self::assertNull($other->consume('ada', 'digest'));
        self::assertSame('one', $this->store->take('a'));
        self::assertNotNull($this->store->consume('ada', 'digest'));
    }

    public function testTheLengthOfTheScopeKeepsItApartFromWhatFollows(): void
    {
        $this->store->put('1a', 'one');

        self::assertNull(new CacheStore($this->pool, new FixedScope('s11'))->take('a'));
    }

    public function testAnEmptyScopeIsRefused(): void
    {
        $this->expectExceptionObject(new LogicException('The scope of the store is empty: every session would share its confirmations.'));

        new CacheStore($this->pool, new FixedScope(''))->find('ada', 'digest');
    }

    public function testThePoolHoldsNeitherThePersonNorTheAction(): void
    {
        $this->store->save(new Confirmation('ada@example.com', 'the-digest', 1, 'id', false));
        $kept = serialize($this->pool->getValues());

        self::assertStringNotContainsString('ada@example.com', $kept);
        self::assertStringNotContainsString('the-digest', $kept);
    }

    public function testTwoSessionsOfOnePersonShareNoConfirmation(): void
    {
        $first = $this->request();
        $second = $this->request();
        $requests = new RequestStack([$first]);
        $store = new CacheStore($this->pool, new SessionScope($requests));

        $store->save(new Confirmation('ada', 'digest', 1, 'id', false));
        $first->getSession()->migrate();
        self::assertNotNull($store->find('ada', 'digest'));
        $requests->push($second);
        self::assertNull($store->find('ada', 'digest'));
        $requests->pop();
        self::assertNotNull($store->find('ada', 'digest'));
        $first->getSession()->invalidate();
        self::assertNull($store->find('ada', 'digest'));
    }

    public function testADamagedScopeOfTheSessionIsMadeAgain(): void
    {
        $request = $this->request();
        $requests = new RequestStack([$request]);
        $scope = new SessionScope($requests);

        foreach (['', 42] as $damaged) {
            $request->getSession()->set('_phil_webauthn_step_up.scope', $damaged);

            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $scope->current());
            self::assertSame($scope->current(), $scope->current());
        }
    }

    private function request(): Request
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    public function testAChallengeLivesAsLongAsTheLongestTimeout(): void
    {
        $this->store->put('a', 'one');
        $this->store->put('b', 'two');

        $this->clock->sleep(RelyingParty::MAX_TIMEOUT - 1);
        self::assertSame('one', $this->store->take('a'));

        $this->clock->sleep(1);
        self::assertNull($this->store->take('b'));
    }

    public function testAConfirmationLivesAsLongAsTheLongestFreshness(): void
    {
        $this->store->save(new Confirmation('ada', 'a', 1, 'id', false));
        $this->store->save(new Confirmation('ada', 'b', 1, 'id', false));

        $this->clock->sleep(SensitiveAction::MAX_AGE - 1);
        self::assertNotNull($this->store->find('ada', 'a'));

        $this->clock->sleep(1);
        self::assertNull($this->store->find('ada', 'b'));
    }

    public function testNothingIsGivenBackThatThePoolCouldNotDelete(): void
    {
        $pool = new UndeletablePool(new ArrayAdapter());
        $store = new CacheStore($pool, new FixedScope('s1'));
        $store->put('a', 'one');
        $store->save(new Confirmation('ada', 'digest', 1, 'id', false));

        self::assertNull($store->take('a'));
        self::assertNull($store->consume('ada', 'digest'));
        self::assertNotNull($store->find('ada', 'digest'));
        self::assertSame(2, $pool->deletes);
    }

    public function testNothingToConsumeDeletesNothing(): void
    {
        $pool = new UndeletablePool(new ArrayAdapter());
        $store = new CacheStore($pool, new FixedScope('s1'));

        self::assertNull($store->take('a'));
        self::assertNull($store->consume('ada', 'digest'));
        self::assertSame(0, $pool->deletes);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function damagedEntries(): iterable
    {
        $good = [1, 'id', false];

        yield 'not a list' => ['x'];
        yield 'a time that is text' => [['1'] + $good];
        yield 'an identifier that is not text' => [[1 => 1] + $good];
        yield 'a flag that is not a boolean' => [[2 => 0] + $good];
        yield 'a member missing' => [\array_slice($good, 0, 2)];
        yield 'an entry of an earlier version' => [['ada', 'digest', 1, 'id', false]];
    }

    #[DataProvider('damagedEntries')]
    public function testADamagedEntryIsNoConfirmation(mixed $entry): void
    {
        $this->pool->save($this->pool->getItem('step_up.'.hash('sha224', 'confirmation:2:s13:adadigest'))->set($entry));
        $this->pool->save($this->pool->getItem('step_up.'.hash('sha224', 'challenge:2:s1key'))->set(42));

        self::assertNull($this->store->find('ada', 'digest'));
        self::assertNull($this->store->consume('ada', 'digest'));
        self::assertNull($this->store->take('key'));
    }
}
