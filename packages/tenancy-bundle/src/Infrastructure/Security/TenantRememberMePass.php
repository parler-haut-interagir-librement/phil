<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Security;

use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\RememberMe\PersistentRememberMeHandler;
use Symfony\Component\Security\Http\RememberMe\SignatureRememberMeHandler;

/**
 * Wraps the "remember me" handler of each firewall whose accounts are scoped to a tenant in
 * {@see TenantRememberMeHandler}.
 *
 * A firewall whose provider is not scoped keeps its cookie as Symfony writes it. The provider of a custom handler
 * cannot be told: it is wrapped as soon as any provider is scoped.
 */
final class TenantRememberMePass implements CompilerPassInterface
{
    /**
     * Followed by the name of the firewall: the handler of the firewall, once wrapped.
     */
    public const string INNER_PREFIX = 'phil_tenancy.remember_me_handler.inner.';

    private const string HANDLER_PREFIX = 'security.authenticator.remember_me_handler.';

    private const string HANDLER_TAG = 'security.remember_me_handler';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(SignInReach::class)) {
            return;
        }

        $names = $container->hasParameter('security.firewalls') ? $container->getParameter('security.firewalls') : [];

        foreach (\is_array($names) ? $names : [] as $firewall) {
            if (\is_string($firewall) && $container->hasDefinition(self::HANDLER_PREFIX.$firewall)) {
                $this->wrap($container, $firewall);
            }
        }
    }

    private function wrap(ContainerBuilder $container, string $firewall): void
    {
        $id = self::HANDLER_PREFIX.$firewall;
        $handler = $container->getDefinition($id);
        $secrets = ['%kernel.secret%'];

        if (\in_array($handler->getClass(), [SignatureRememberMeHandler::class, PersistentRememberMeHandler::class], true)) {
            if (!$this->isScoped($container, $handler->getArgument(1))) {
                return;
            }

            $options = $handler->getArgument(3);
            $secrets = \is_array($options) ? $options['secret'] ?? $secrets : $secrets;
        } elseif (!$this->hasScopedProvider($container)) {
            return;
        }

        $handler->clearTag(self::HANDLER_TAG);
        $container->setDefinition(self::INNER_PREFIX.$firewall, $handler);
        $container->setDefinition($id, new Definition(TenantRememberMeHandler::class, [
            new Reference(self::INNER_PREFIX.$firewall),
            new Reference(TenantContext::class),
            new Reference(SignInReach::class),
            new Reference('request_stack'),
            $firewall,
            $secrets,
        ])->addTag(self::HANDLER_TAG, ['firewall' => $firewall]));
    }

    private function hasScopedProvider(ContainerBuilder $container): bool
    {
        return array_any($container->getDefinitions(), fn (Definition $definition): bool => $this->scopes($definition));
    }

    /**
     * Whether a user provider is scoped to a tenant, or hands its accounts over from one that is: a chain, a decorator.
     *
     * @param array<string, true> $seen
     */
    private function isScoped(ContainerBuilder $container, mixed $provider, array $seen = []): bool
    {
        if ($provider instanceof Reference) {
            if (isset($seen[(string) $provider]) || !$container->has((string) $provider)) {
                return false;
            }

            $seen[(string) $provider] = true;
            $provider = $container->findDefinition((string) $provider);
        }

        if (!$provider instanceof Definition || !is_a((string) $provider->getClass(), UserProviderInterface::class, true)) {
            return false;
        }

        if ($this->scopes($provider)) {
            return true;
        }

        return array_any($this->flat($provider->getArguments()), fn (mixed $argument): bool => $this->isScoped($container, $argument, $seen));
    }

    /**
     * @param array<array-key, mixed> $arguments
     *
     * @return list<mixed> the arguments, and those held by a list or an iterator of services
     */
    private function flat(array $arguments): array
    {
        $flat = [];

        foreach ($arguments as $argument) {
            $argument = $argument instanceof IteratorArgument ? $argument->getValues() : $argument;
            $flat = [...$flat, ...\is_array($argument) ? $this->flat($argument) : [$argument]];
        }

        return $flat;
    }

    private function scopes(Definition $provider): bool
    {
        return \in_array($provider->getClass(), [TenantScopedUserProvider::class, TenantUserProviders::class], true);
    }
}
