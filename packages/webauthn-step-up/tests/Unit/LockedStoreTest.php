<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use Override;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Memory\InMemoryStore;
use Phil\WebauthnStepUp\Symfony\LockedStore;
use Phil\WebauthnStepUp\Tests\Support\FailingStore;
use Phil\WebauthnStepUp\Tests\Support\RecordingLockStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Lock\LockFactory;

#[CoversClass(LockedStore::class)]
final class LockedStoreTest extends TestCase
{
    private RecordingLockStore $locks;

    private InMemoryStore $inner;

    private LockedStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->locks = new RecordingLockStore();
        $this->inner = new InMemoryStore();
        $this->store = new LockedStore($this->inner, $this->inner, new LockFactory($this->locks));
    }

    public function testAChallengeIsPutAndTakenUnderTheLockOfItsKey(): void
    {
        $lock = $this->lockName('challenge:key');
        $this->store->put('key', 'value');

        self::assertSame(['take '.$lock, \sprintf('keep %s 30s', $lock), 'release '.$lock], $this->locks->log);

        $this->locks->log = [];

        self::assertSame('value', $this->store->take('key'));
        self::assertNull($this->inner->take('key'));
        self::assertSame(['take '.$lock, \sprintf('keep %s 30s', $lock), 'release '.$lock], $this->locks->log);
    }

    public function testAConfirmationIsSavedAndConsumedUnderTheLockOfItsPersonAndAction(): void
    {
        $lock = $this->lockName("confirmation:4:ada\x00digest");
        $confirmation = new Confirmation("ada\x00", 'digest', 1000, 'id', true);
        $this->store->save($confirmation);

        self::assertSame($confirmation, $this->inner->find("ada\x00", 'digest'));
        self::assertSame(['take '.$lock, \sprintf('keep %s 30s', $lock), 'release '.$lock], $this->locks->log);

        $this->locks->log = [];

        self::assertSame($confirmation, $this->store->consume("ada\x00", 'digest'));
        self::assertNull($this->store->consume("ada\x00", 'digest'));
        self::assertSame(['take '.$lock, \sprintf('keep %s 30s', $lock), 'release '.$lock, 'take '.$lock, \sprintf('keep %s 30s', $lock), 'release '.$lock], $this->locks->log);
    }

    public function testAFindTakesNoLock(): void
    {
        $this->inner->save(new Confirmation('ada', 'digest', 1000, 'id', false));

        self::assertSame(1000, $this->store->find('ada', 'digest')?->confirmedAt);
        self::assertNull($this->store->find('ada', 'other'));
        self::assertSame([], $this->locks->log);
    }

    public function testTheLengthOfThePersonKeepsTwoLocksApart(): void
    {
        $this->store->consume('ab', 'c');
        $this->store->consume('a', 'bc');

        self::assertSame('take '.$this->lockName('confirmation:2:abc'), $this->locks->log[0]);
        self::assertSame('take '.$this->lockName('confirmation:1:abc'), $this->locks->log[3]);
    }

    public function testAConsumeWaitsForTheLockHeldElsewhere(): void
    {
        $lock = $this->lockName('confirmation:3:adadigest');
        $this->inner->save(new Confirmation('ada', 'digest', 1000, 'id', false));
        $this->locks->refusals[$lock] = 1;

        self::assertNotNull($this->store->consume('ada', 'digest'));
        self::assertSame(['refuse '.$lock, 'take '.$lock, \sprintf('keep %s 30s', $lock), 'release '.$lock], $this->locks->log);
    }

    public function testTheLockIsReleasedWhenTheStoreFails(): void
    {
        $failing = new FailingStore();
        $store = new LockedStore($failing, $failing, new LockFactory($this->locks));

        foreach ([static fn () => $store->put('k', 'v'), static fn (): ?string => $store->take('k'), static fn () => $store->save(new Confirmation('ada', 'd', 1, 'id', false)), static fn (): ?Confirmation => $store->consume('ada', 'd')] as $call) {
            try {
                $call();
                self::fail('The store should have failed.');
            } catch (RuntimeException $runtimeException) {
                self::assertSame('down', $runtimeException->getMessage());
            }

            self::assertStringStartsWith('release ', (string) array_pop($this->locks->log));
        }
    }

    private function lockName(string $name): string
    {
        return 'phil_webauthn_step_up.'.hash('sha256', $name);
    }
}
