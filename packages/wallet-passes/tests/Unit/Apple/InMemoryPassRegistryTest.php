<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Apple;

use Override;
use Phil\WalletPasses\Apple\PassRegistry;
use Phil\WalletPasses\Memory\InMemoryPassRegistry;
use Phil\WalletPasses\Test\PassRegistryContract;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryPassRegistry::class)]
final class InMemoryPassRegistryTest extends PassRegistryContract
{
    #[Override]
    protected function createRegistry(): PassRegistry
    {
        return new InMemoryPassRegistry();
    }

    #[Override]
    protected function addPass(PassRegistry $registry, string $passType, string $serial, string $tokenKey): void
    {
        self::assertInstanceOf(InMemoryPassRegistry::class, $registry);
        $registry->add($passType, $serial, $tokenKey);
    }

    #[Override]
    protected function changePass(PassRegistry $registry, string $passType, string $serial): void
    {
        self::assertInstanceOf(InMemoryPassRegistry::class, $registry);
        $registry->markChanged($passType, $serial);
    }

    public function testThePushTokensAreAList(): void
    {
        $registry = new InMemoryPassRegistry();
        $registry->register('other', 'aa', 'pass.example', '1');
        $registry->register('device', 'bb', 'pass.example', '2');

        self::assertSame(['bb'], $registry->pushTokens('pass.example', '2'));
    }

    public function testTheTypeAndTheSerialNumberAreNotMixedUp(): void
    {
        $registry = new InMemoryPassRegistry();
        $registry->add('pass.a', 'b1', 'k1');
        $registry->add('pass.ab', '1', 'k2');

        self::assertSame('k1', $registry->tokenKey('pass.a', 'b1'));
    }
}
