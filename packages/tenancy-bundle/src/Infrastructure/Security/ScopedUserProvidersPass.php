<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Security;

use Override;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Finishes the scoped sessions once SecurityBundle has registered its firewalls and its providers.
 *
 * The context listener tries every provider of `security.providers` in turn, so one left unscoped would refresh the
 * account a scoped one refused. SecurityBundle gives it a provider declared by `id` under the id of the service rather
 * than under the alias `security.user.provider.concrete.<name>`, which is the one decorated: the listener is pointed at
 * the alias instead. The service itself is not decorated, since the application may ask for it by its class.
 */
final class ScopedUserProvidersPass implements CompilerPassInterface
{
    /**
     * The prefix of the decorator of each scoped provider.
     */
    public const string DECORATOR_PREFIX = 'phil_tenancy.scoped_user_provider.';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(RememberSignInTenant::class)) {
            return;
        }

        $container->getDefinition(RememberSignInTenant::class)->setArgument(1, ServiceLocatorTagPass::register($container, $this->firewalls($container)));

        if ($container->hasDefinition('security.context_listener')) {
            $providers = $container->getDefinition('security.context_listener')->getArgument(1);

            if ($providers instanceof IteratorArgument) {
                $providers->setValues($this->scoped($container, $providers->getValues()));
            }
        }
    }

    /**
     * @return array<string, Reference> the configuration of each firewall, by its name
     */
    private function firewalls(ContainerBuilder $container): array
    {
        $firewalls = [];
        $names = $container->hasParameter('security.firewalls') ? $container->getParameter('security.firewalls') : [];

        foreach (\is_array($names) ? $names : [] as $name) {
            if (\is_string($name)) {
                $firewalls[$name] = new Reference('security.firewall.map.config.'.$name);
            }
        }

        return $firewalls;
    }

    /**
     * @param array<array-key, mixed> $providers
     *
     * @return array<array-key, mixed>
     */
    private function scoped(ContainerBuilder $container, array $providers): array
    {
        $aliases = [];

        foreach (array_keys($container->getDefinitions()) as $id) {
            if (str_starts_with($id, self::DECORATOR_PREFIX)) {
                $provider = substr($id, \strlen(self::DECORATOR_PREFIX));
                $aliases[$this->target($container, $provider)] = $provider;
            }
        }

        return array_map(static fn (mixed $provider): mixed => $provider instanceof Reference && isset($aliases[(string) $provider]) ? new Reference($aliases[(string) $provider]) : $provider, $providers);
    }

    private function target(ContainerBuilder $container, string $id): string
    {
        while ($container->hasAlias($id)) {
            $id = (string) $container->getAlias($id);
        }

        return $id;
    }
}
