<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Test;

use Phil\WalletPasses\Apple\ChangedPasses;
use Phil\WalletPasses\Apple\PassRegistry;
use PHPUnit\Framework\TestCase;

/**
 * What every `PassRegistry` passes: the test of an implementation extends this case.
 */
abstract class PassRegistryContract extends TestCase
{
    protected const string TYPE = 'pass.example.ticket';

    private const string FIRST = '0190f6a0-0000-7000-8000-000000000001';

    private const string SECOND = '0190f6a0-0000-7000-8000-000000000002';

    /**
     * A registry with no pass and no device.
     */
    abstract protected function createRegistry(): PassRegistry;

    /**
     * Records a pass given in that registry, as the application does.
     */
    abstract protected function addPass(PassRegistry $registry, string $passType, string $serial, string $tokenKey): void;

    /**
     * Records that the content of a pass changed.
     */
    abstract protected function changePass(PassRegistry $registry, string $passType, string $serial): void;

    public function testThePassKeepsTheNameOfItsSecret(): void
    {
        $registry = $this->registry();

        self::assertSame('k1', $registry->tokenKey(self::TYPE, self::FIRST));
        self::assertNull($registry->tokenKey(self::TYPE, 'unknown'));
        self::assertNull($registry->tokenKey('pass.example.other', self::FIRST));
    }

    public function testADeviceRegistersOnceForAPass(): void
    {
        $registry = $this->registry();

        self::assertTrue($registry->register('device', 'aa', self::TYPE, self::FIRST));
        self::assertFalse($registry->register('device', 'aa', self::TYPE, self::FIRST));
        self::assertTrue($registry->register('device', 'aa', self::TYPE, self::SECOND));
        self::assertSame(['aa'], $this->tokens($registry, self::FIRST));
    }

    public function testDevicesAreToldApartByTheCaseOfTheirIdentifier(): void
    {
        $registry = $this->registry();

        self::assertTrue($registry->register('Device', 'aa', self::TYPE, self::FIRST));
        self::assertTrue($registry->register('device', 'bb', self::TYPE, self::FIRST));
        self::assertSame(['aa', 'bb'], $this->tokens($registry, self::FIRST));
    }

    public function testANewPushTokenReplacesTheOneOfTheWholeDevice(): void
    {
        $registry = $this->registry();
        $registry->register('device', 'aa', self::TYPE, self::FIRST);
        $registry->register('device', 'bb', self::TYPE, self::SECOND);

        self::assertSame(['bb'], $this->tokens($registry, self::FIRST));
        self::assertSame(['bb'], $this->tokens($registry, self::SECOND));
    }

    public function testWithoutATagEveryPassOfTheDeviceIsGiven(): void
    {
        $registry = $this->registry();
        $registry->register('device', 'aa', self::TYPE, self::FIRST);
        $registry->register('device', 'aa', self::TYPE, self::SECOND);

        self::assertSame([self::FIRST, self::SECOND], $this->serials($registry->changedSince('device', self::TYPE, null)));
        self::assertNull($registry->changedSince('device', 'pass.example.other', null));
        self::assertNull($registry->changedSince('unknown', self::TYPE, null));
    }

    public function testATagGivesOnlyWhatChangedAfterIt(): void
    {
        $registry = $this->registry();
        $registry->register('device', 'aa', self::TYPE, self::FIRST);
        $registry->register('device', 'aa', self::TYPE, self::SECOND);

        $all = $registry->changedSince('device', self::TYPE, null);
        self::assertNotNull($all);
        self::assertNull($registry->changedSince('device', self::TYPE, $all->tag));

        $this->changePass($registry, self::TYPE, self::SECOND);
        $changed = $registry->changedSince('device', self::TYPE, $all->tag);
        self::assertInstanceOf(ChangedPasses::class, $changed);
        self::assertSame([self::SECOND], $this->serials($changed));
        self::assertNotSame($all->tag, $changed->tag);
        self::assertNull($registry->changedSince('device', self::TYPE, $changed->tag));

        // The older tag still gives the change: a phone that missed an answer asks again.
        self::assertSame([self::SECOND], $this->serials($registry->changedSince('device', self::TYPE, $all->tag)));
    }

    public function testATagTheRegistryDoesNotKnowGivesEveryPass(): void
    {
        $registry = $this->registry();
        $registry->register('device', 'aa', self::TYPE, self::FIRST);

        $tag = $registry->changedSince('device', self::TYPE, null)->tag ?? '';

        foreach (['', 'yesterday', '999999999999999', '99999999999999999999999999', 'x'.$tag, $tag.'x', $tag."\n"] as $unknown) {
            self::assertSame([self::FIRST], $this->serials($registry->changedSince('device', self::TYPE, $unknown)), $unknown);
        }
    }

    public function testAnUnregisteredPassIsNoLongerGiven(): void
    {
        $registry = $this->registry();
        $registry->register('device', 'aa', self::TYPE, self::FIRST);
        $registry->register('device', 'aa', self::TYPE, self::SECOND);
        $registry->unregister('device', self::TYPE, self::FIRST);
        $registry->unregister('device', self::TYPE, self::FIRST);
        $registry->unregister('unknown', self::TYPE, self::FIRST);

        self::assertSame([], $this->tokens($registry, self::FIRST));
        self::assertSame([self::SECOND], $this->serials($registry->changedSince('device', self::TYPE, null)));
    }

    public function testAForgottenPushTokenTakesItsDeviceOnly(): void
    {
        $registry = $this->registry();
        $registry->register('device', 'aa', self::TYPE, self::FIRST);
        $registry->register('other', 'bb', self::TYPE, self::FIRST);
        $registry->forgetPushToken('aa');
        $registry->forgetPushToken('cc');

        self::assertSame(['bb'], $this->tokens($registry, self::FIRST));
        self::assertNull($registry->changedSince('device', self::TYPE, null));
        self::assertTrue($registry->register('device', 'dd', self::TYPE, self::FIRST));
    }

    private function registry(): PassRegistry
    {
        $registry = $this->createRegistry();
        $this->addPass($registry, self::TYPE, self::FIRST, 'k1');
        $this->addPass($registry, self::TYPE, self::SECOND, 'k2');

        return $registry;
    }

    /**
     * @return list<string>
     */
    private function tokens(PassRegistry $registry, string $serial): array
    {
        $tokens = [];

        foreach ($registry->pushTokens(self::TYPE, $serial) as $token) {
            $tokens[] = $token;
        }

        sort($tokens);

        return $tokens;
    }

    /**
     * @return list<string>
     */
    private function serials(?ChangedPasses $changed): array
    {
        $serials = $changed->serials ?? [];
        sort($serials);

        return $serials;
    }
}
