<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Phil\IdentityProviderAppleBundle\Application\SignInAttempt;
use Phil\IdentityProviderAppleBundle\Application\SignInAttempts;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\RefusingPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SignInAttempts::class)]
#[CoversClass(SignInAttempt::class)]
final class SignInAttemptsTest extends TestCase
{
    public function testAnAttemptIsKeptUnderTheHashOfItsStateAndTakenOnce(): void
    {
        $pool = new ArrayAdapter();
        $attempts = new SignInAttempts($pool);
        $attempt = new SignInAttempt('nonce', 'https://example.com/cb', FakeApple::NOW, hash('sha256', 'browser'));

        self::assertTrue($attempts->save('state', $attempt));
        self::assertFalse($pool->hasItem(SignInAttempts::PREFIX.'state'));
        self::assertTrue($pool->hasItem(SignInAttempts::PREFIX.hash('sha256', 'state')));
        self::assertNull($attempts->take('other'));
        self::assertEquals($attempt, $attempts->take('state'));
        self::assertNull($attempts->take('state'));
        self::assertFalse($pool->hasItem(SignInAttempts::PREFIX.hash('sha256', 'state')));
    }

    public function testAnAttemptIsKeptForTheLifetimeOfASignIn(): void
    {
        $clock = new MockClock('@'.FakeApple::NOW);
        $attempts = new SignInAttempts(new ArrayAdapter(clock: $clock), 60);
        $attempts->save('kept', new SignInAttempt('n', 'u', FakeApple::NOW, 'b'));
        $attempts->save('lost', new SignInAttempt('n', 'u', FakeApple::NOW, 'b'));

        $clock->sleep(59);
        self::assertNotNull($attempts->take('kept'));
        $clock->sleep(1);
        self::assertNull($attempts->take('lost'));
    }

    public function testAnAttemptIsKeptTenMinutesByDefault(): void
    {
        $clock = new MockClock('@'.FakeApple::NOW);
        $attempts = new SignInAttempts(new ArrayAdapter(clock: $clock));
        $attempts->save('kept', new SignInAttempt('n', 'u', FakeApple::NOW, 'b'));
        $attempts->save('lost', new SignInAttempt('n', 'u', FakeApple::NOW, 'b'));

        $clock->sleep(599);
        self::assertNotNull($attempts->take('kept'));
        $clock->sleep(1);
        self::assertNull($attempts->take('lost'));
    }

    public function testThePoolMaySayItKeptNothing(): void
    {
        self::assertFalse(new SignInAttempts(new RefusingPool())->save('state', new SignInAttempt('n', 'u', 1, 'b')));
    }

    #[DataProvider('notAttempts')]
    public function testWhatIsNotAnAttemptIsTakenAndIgnored(mixed $held): void
    {
        $pool = new ArrayAdapter();
        $key = SignInAttempts::PREFIX.hash('sha256', 'state');
        $pool->save($pool->getItem($key)->set($held));

        self::assertNull(new SignInAttempts($pool)->take('state'));
        self::assertFalse($pool->hasItem($key));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notAttempts(): iterable
    {
        $attempt = ['nonce' => 'n', 'redirect_uri' => 'u', 'started_at' => 1, 'browser' => 'b'];

        yield 'a string' => ['attempt'];
        yield 'no nonce' => [['nonce' => null] + $attempt];
        yield 'no redirect URI' => [['redirect_uri' => 7] + $attempt];
        yield 'a start that is not a number' => [['started_at' => '1'] + $attempt];
        yield 'no browser' => [['browser' => null] + $attempt];
    }
}
