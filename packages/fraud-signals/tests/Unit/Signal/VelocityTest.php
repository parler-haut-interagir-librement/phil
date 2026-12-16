<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit\Signal;

use Phil\FraudSignals\Contract\CounterStoreInterface;
use Phil\FraudSignals\Digester;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\InMemoryCounterStore;
use Phil\FraudSignals\Signal\Velocity;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\VelocityKey;
use Phil\FraudSignals\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Velocity::class)]
#[CoversClass(Finding::class)]
#[CoversClass(Weight::class)]
final class VelocityTest extends TestCase
{
    private const string SECRET = 'a secret of at least thirty-two bytes';

    public function testAboveTheLimitWithinTheWindow(): void
    {
        $clock = new MockClock('2026-12-04 10:00:00');
        $signal = new Velocity(VelocityKey::ShippingAddress, new Digester(self::SECRET), new InMemoryCounterStore($clock), 2, 3600, 30);
        $order = Submission::order(shippingAddress: '12 rue Sainte-Anne');

        self::assertSame('velocity.shipping-address', $signal->name());
        self::assertNull($signal->inspect($order));
        self::assertNull($signal->inspect(Submission::order(shippingAddress: '12, RUE SAINTE ANNE')));

        $finding = $signal->inspect($order);

        self::assertNotNull($finding);
        self::assertSame('velocity.shipping-address', $finding->signal);
        self::assertSame('velocity.exceeded', $finding->reason);
        self::assertSame('3 submissions with the same shipping address within 3600 seconds, above 2.', $finding->message);
        self::assertSame(['key' => 'shipping-address', 'count' => 3, 'limit' => 2, 'windowSeconds' => 3600], $finding->parameters);
        self::assertSame(30, $finding->weight);
        self::assertNull($signal->inspect(Submission::order(shippingAddress: '13 rue Sainte-Anne')));

        $clock->sleep(3600);

        self::assertNull($signal->inspect($order));
    }

    public function testTheStoreSeesOnlyTheDigest(): void
    {
        $store = new class implements CounterStoreInterface {
            /** @var list<array{string, int}> */
            public array $hits = [];

            public function hit(string $key, int $windowSeconds): int
            {
                $this->hits[] = [$key, $windowSeconds];

                return 1;
            }
        };
        $digester = new Digester(self::SECRET);
        $signal = new Velocity(VelocityKey::Email, $digester, $store, 1, 60, 10);
        $signUp = Submission::signUp(email: 'ana@example.org');

        self::assertNull($signal->inspect($signUp));
        self::assertNull($signal->inspect(Submission::signUp()));
        self::assertSame([['velocity.email:'.$digester->digest(VelocityKey::Email, $signUp), 60]], $store->hits);
    }

    public function testTheBounds(): void
    {
        $digester = new Digester(self::SECRET);
        $store = new InMemoryCounterStore(new MockClock());
        new Velocity(VelocityKey::IpNetwork, $digester, $store, 1, 1, 1);
        new Velocity(VelocityKey::IpNetwork, $digester, $store, 10_000, 2_592_000, 100);

        $cases = [
            [0, 60, 10, 'The limit of a velocity is 1 to 10000.'],
            [10_001, 60, 10, 'The limit of a velocity is 1 to 10000.'],
            [1, 0, 10, 'The window of a velocity, in seconds, is 1 to 2592000.'],
            [1, 2_592_001, 10, 'The window of a velocity, in seconds, is 1 to 2592000.'],
            [1, 60, 0, 'The weight of a signal is 1 to 100.'],
            [1, 60, 101, 'The weight of a signal is 1 to 100.'],
        ];

        foreach ($cases as [$limit, $window, $weight, $message]) {
            try {
                new Velocity(VelocityKey::IpNetwork, $digester, $store, $limit, $window, $weight);
                self::fail('The signal was built.');
            } catch (InvalidConfiguration $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }
}
