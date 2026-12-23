<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Infrastructure\Console\DestroyTenantKeysCommand;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantDataKeys;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantEncryptedColumns;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantKeyGuard;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantKeysPass;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantScopedEnvelopes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Parameter;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\DataKeyStore;
use Symfony\Component\KeyManagement\StoredEnvelopeEncrypter;

/**
 * What the pass registers, on a container laid out as KeyManagementBundle lays out its data key store.
 */
#[CoversClass(TenantKeysPass::class)]
final class TenantKeysPassTest extends TestCase
{
    public function testTheStoreGivesEachTenantItsDataKeys(): void
    {
        $container = $this->container();

        new TenantKeysPass()->process($container);

        self::assertSame([TenantKeysPass::ENCRYPTER, null, 0], $container->getDefinition(TenantScopedEnvelopes::class)->getDecoratedService());
        self::assertEquals(
            [new Reference('.inner'), new Reference(TenantContext::class), new Reference(TenantEncryptedColumns::class)],
            $container->getDefinition(TenantScopedEnvelopes::class)->getArguments(),
        );
        self::assertEquals([new Reference('doctrine')], $container->getDefinition(TenantEncryptedColumns::class)->getArguments());
        self::assertSame([['event' => 'onFlush']], $container->getDefinition(TenantKeyGuard::class)->getTag('doctrine.event_listener'));
        self::assertEquals(
            [new Reference(TenantEncryptedColumns::class), new Reference(TenantContext::class)],
            $container->getDefinition(TenantKeyGuard::class)->getArguments(),
        );
        self::assertEquals(
            [new Reference('doctrine.dbal.tenants_connection'), 'tenant_data_keys', new Reference(TenantKeysPass::STORE)],
            $container->getDefinition(TenantDataKeys::class)->getArguments(),
        );
        self::assertTrue($container->getDefinition(TenantDataKeys::class)->isPublic());
        self::assertTrue($container->getDefinition(DestroyTenantKeysCommand::class)->hasTag('console.command'));
        self::assertEquals([new Reference(TenantDataKeys::class)], $container->getDefinition(DestroyTenantKeysCommand::class)->getArguments());
    }

    public function testTheColumnsAreKeptInTheSystemCacheOutOfDebugMode(): void
    {
        $container = $this->container();
        $container->register('cache.system');
        $container->setParameter('kernel.debug', false);

        new TenantKeysPass()->process($container);

        self::assertEquals(
            [new Reference('doctrine'), new Reference('cache.system'), new Parameter('container.build_id')],
            $container->getDefinition(TenantEncryptedColumns::class)->getArguments(),
        );
    }

    /**
     * @param bool|null $debug `null` for a container without the parameter
     */
    #[TestWith([true, true])]
    #[TestWith([null, true])]
    #[TestWith([false, false])]
    public function testTheColumnsAreReadAgainByEachProcessOtherwise(?bool $debug, bool $cache): void
    {
        $container = $this->container();

        if (null !== $debug) {
            $container->setParameter('kernel.debug', $debug);
        }

        if ($cache) {
            $container->register('cache.system');
        }

        new TenantKeysPass()->process($container);

        self::assertEquals([new Reference('doctrine')], $container->getDefinition(TenantEncryptedColumns::class)->getArguments());
    }

    public function testNothingIsRegisteredWhenTurnedOff(): void
    {
        $container = $this->container();
        $container->setParameter(TenantKeysPass::ENABLED_PARAMETER, false);

        new TenantKeysPass()->process($container);

        $this->assertNothingRegistered($container);
    }

    public function testNothingIsRegisteredWithoutTheParameter(): void
    {
        $container = $this->container();
        $container->getParameterBag()->remove(TenantKeysPass::ENABLED_PARAMETER);

        new TenantKeysPass()->process($container);

        $this->assertNothingRegistered($container);
    }

    public function testNothingIsRegisteredWithoutTheStoreBackedEncrypter(): void
    {
        $container = $this->container();
        $container->removeDefinition(TenantKeysPass::ENCRYPTER);

        new TenantKeysPass()->process($container);

        $this->assertNothingRegistered($container);
    }

    public function testNothingIsRegisteredWithoutTheStore(): void
    {
        $container = $this->container();
        $container->removeDefinition(TenantKeysPass::STORE);

        new TenantKeysPass()->process($container);

        $this->assertNothingRegistered($container);
    }

    public function testNothingIsRegisteredWithoutDoctrine(): void
    {
        $container = $this->container();
        $container->removeDefinition('doctrine');

        new TenantKeysPass()->process($container);

        $this->assertNothingRegistered($container);
    }

    private function assertNothingRegistered(ContainerBuilder $container): void
    {
        foreach ([TenantEncryptedColumns::class, TenantScopedEnvelopes::class, TenantKeyGuard::class, TenantDataKeys::class, DestroyTenantKeysCommand::class] as $id) {
            self::assertFalse($container->hasDefinition($id), $id);
        }
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter(TenantKeysPass::ENABLED_PARAMETER, true);
        $container->register('doctrine');
        $container->register(TenantKeysPass::STORE, DataKeyStore::class)->setArguments([
            new Reference('doctrine.dbal.tenants_connection'),
            new Reference('.key_management.store.clients'),
            'local',
            'k1',
            'secret',
            'tenant_data_keys',
        ]);
        $container->register(TenantKeysPass::ENCRYPTER, StoredEnvelopeEncrypter::class)->setArguments([new Reference(TenantKeysPass::STORE)]);

        return $container;
    }
}
