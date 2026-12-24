<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Security;

use Phil\TenancyBundle\Infrastructure\Security\RememberSignInTenant;
use Phil\TenancyBundle\Infrastructure\Security\ScopedUserProvidersPass;
use Phil\TenancyBundle\Infrastructure\Security\TenantScopedUserProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Http\Firewall\ContextListener;

#[CoversClass(ScopedUserProvidersPass::class)]
final class ScopedUserProvidersPassTest extends TestCase
{
    public function testTheFirewallRefreshesThroughTheScopedProviders(): void
    {
        $container = $this->container();
        $container->setAlias('security.user.provider.concrete.club', 'app.alias');
        $container->setAlias('app.alias', 'app.club_provider');
        $container->register(ScopedUserProvidersPass::DECORATOR_PREFIX.'security.user.provider.concrete.club', TenantScopedUserProvider::class);
        $container->register(ScopedUserProvidersPass::DECORATOR_PREFIX.'security.user.provider.concrete.staff', TenantScopedUserProvider::class);

        $providers = new IteratorArgument([new Reference('app.club_provider'), new Reference('security.user.provider.concrete.staff'), new Reference('app.unscoped'), 'other']);
        $container->register('security.context_listener', ContextListener::class)->setArguments([new Reference('token_storage'), $providers]);

        new ScopedUserProvidersPass()->process($container);

        self::assertEquals([new Reference('security.user.provider.concrete.club'), new Reference('security.user.provider.concrete.staff'), new Reference('app.unscoped'), 'other'], $providers->getValues());
    }

    public function testTheListenerReadsTheConfigurationOfEachFirewall(): void
    {
        $container = $this->container();
        $container->setParameter('security.firewalls', ['main', 'admin']);
        $container->register('security.context_listener', ContextListener::class)->setArguments([new Reference('token_storage'), []]);

        new ScopedUserProvidersPass()->process($container);

        self::assertEquals([
            'admin' => new ServiceClosureArgument(new Reference('security.firewall.map.config.admin')),
            'main' => new ServiceClosureArgument(new Reference('security.firewall.map.config.main')),
        ], $this->firewalls($container));
    }

    public function testWithoutFirewallsNoneIsRead(): void
    {
        $container = $this->container();

        new ScopedUserProvidersPass()->process($container);

        self::assertSame([], $this->firewalls($container));
    }

    public function testNothingChangesWhileTheSessionsAreNotScoped(): void
    {
        $container = new ContainerBuilder();
        $before = array_keys($container->getDefinitions());

        new ScopedUserProvidersPass()->process($container);

        self::assertSame($before, array_keys($container->getDefinitions()));
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(RememberSignInTenant::class);

        return $container;
    }

    private function firewalls(ContainerBuilder $container): mixed
    {
        $locator = $container->getDefinition(RememberSignInTenant::class)->getArgument(1);
        self::assertInstanceOf(Reference::class, $locator);

        return $container->getDefinition((string) $locator)->getArgument(0);
    }
}
