<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\KeyManagement;

use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Infrastructure\Console\DestroyTenantKeysCommand;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Parameter;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * Gives each tenant its data keys when Symfony's KeyManagementBundle has a data key store (`key_management.store`) and
 * its Doctrine ORM bridge is installed: {@see TenantScopedEnvelopes} decorates the store-backed encrypter, which the
 * encrypted columns use, {@see TenantKeyGuard} watches every flush, and {@see TenantDataKeys} and its command destroy
 * the keys of a tenant. Without the store, nothing is registered.
 *
 * The connection and the table of the data keys are read on the definition of the store, so that they are always
 * those of the store.
 */
final readonly class TenantKeysPass implements CompilerPassInterface
{
    public const string ENABLED_PARAMETER = '.phil_tenancy.tenant_keys';

    public const string ENCRYPTER = 'key_management.stored_envelope_encrypter';

    public const string STORE = 'key_management.store';

    private const string CACHE = 'cache.system';

    /**
     * The positions of the connection and of the table among the arguments of Symfony's `DataKeyStore`.
     */
    private const int CONNECTION_ARGUMENT = 0;

    private const int TABLE_ARGUMENT = 5;

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (
            !$container->hasParameter(self::ENABLED_PARAMETER)
            || true !== $container->getParameter(self::ENABLED_PARAMETER)
            || !$container->hasDefinition(self::ENCRYPTER)
            || !$container->hasDefinition(self::STORE)
            || !$container->has('doctrine')
            || !class_exists(Encrypted::class)
        ) {
            return;
        }

        $store = $container->getDefinition(self::STORE);

        $container->register(TenantEncryptedColumns::class, TenantEncryptedColumns::class)
            ->setArguments([new Reference('doctrine'), ...$this->cache($container)]);
        $container->register(TenantScopedEnvelopes::class, TenantScopedEnvelopes::class)
            ->setDecoratedService(self::ENCRYPTER)
            ->setArguments([new Reference('.inner'), new Reference(TenantContext::class), new Reference(TenantEncryptedColumns::class)]);
        $container->register(TenantKeyGuard::class, TenantKeyGuard::class)
            ->setArguments([new Reference(TenantEncryptedColumns::class), new Reference(TenantContext::class)])
            ->addTag('doctrine.event_listener', ['event' => 'onFlush']);
        $container->register(TenantDataKeys::class, TenantDataKeys::class)
            ->setArguments([$store->getArgument(self::CONNECTION_ARGUMENT), $store->getArgument(self::TABLE_ARGUMENT), new Reference(self::STORE)])
            ->setPublic(true);

        if (class_exists(ConsoleEvents::class)) {
            $container->register(DestroyTenantKeysCommand::class, DestroyTenantKeysCommand::class)
                ->setArguments([new Reference(TenantDataKeys::class)])
                ->addTag('console.command');
        }
    }

    /**
     * The cache of the columns read from the mapping, and the build of the container their key carries. In debug mode,
     * nothing is kept: an attribute may change between two requests without a new container.
     *
     * @return list<Reference|Parameter>
     */
    private function cache(ContainerBuilder $container): array
    {
        if (!$container->has(self::CACHE) || !$container->hasParameter('kernel.debug') || false !== $container->getParameter('kernel.debug')) {
            return [];
        }

        return [new Reference(self::CACHE), new Parameter('container.build_id')];
    }
}
