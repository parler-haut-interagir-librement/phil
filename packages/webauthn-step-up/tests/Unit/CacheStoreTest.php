<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use Override;
use Phil\WebauthnStepUp\Cache\CacheStore;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\Tests\Support\UndeletablePool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CacheStore::class)]
#[CoversClass(Confirmation::class)]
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
        $this->store = new CacheStore($this->pool);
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
        $this->store->put('confirmation:3:adadigest', 'challenge');
        $this->store->save(new Confirmation('ada', 'digest', 1, 'id', false));

        self::assertSame('challenge', $this->store->take('confirmation:3:adadigest'));
        self::assertNotNull($this->store->find('ada', 'digest'));
    }

    public function testTheKeysAreDigestsEveryPoolAccepts(): void
    {
        $this->store->put('challenge-key', 'value');
        $this->store->save(new Confirmation("ada\x00{}()/\\@:", "\xFF", 1, 'id', false));

        $keys = array_keys($this->pool->getValues());

        self::assertSame([
            'step_up.'.hash('sha224', 'challenge:challenge-key'),
            'step_up.'.hash('sha224', "confirmation:12:ada\x00{}()/\\@:\xFF"),
        ], $keys);

        foreach ($keys as $key) {
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_.]{1,64}$/D', $key);
        }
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
        $store = new CacheStore($pool);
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
        $store = new CacheStore($pool);

        self::assertNull($store->take('a'));
        self::assertNull($store->consume('ada', 'digest'));
        self::assertSame(0, $pool->deletes);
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
    public function testADamagedEntryIsNoConfirmation(mixed $entry): void
    {
        $this->pool->save($this->pool->getItem('step_up.'.hash('sha224', 'confirmation:3:adadigest'))->set($entry));
        $this->pool->save($this->pool->getItem('step_up.'.hash('sha224', 'challenge:key'))->set(42));

        self::assertNull($this->store->find('ada', 'digest'));
        self::assertNull($this->store->consume('ada', 'digest'));
        self::assertNull($this->store->take('key'));
    }
}
