<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\IdentityProviderBundle\Infrastructure\Http\LoginLinkController;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Signs the sign-in links of the bundle's route over the address of the account as well, whatever `signature_properties`
 * says: a link sent to the former address would otherwise still sign in after the change.
 */
final readonly class LoginLinkAddressPass implements CompilerPassInterface
{
    private const string AUTHENTICATOR = 'security.authenticator.login_link';

    private const string HASHER = 'security.authenticator.login_link_signature_hasher';

    private const int PROPERTIES = 1;

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->getDefinitions() as $id => $definition) {
            if (!$definition instanceof ChildDefinition || self::AUTHENTICATOR !== $definition->getParent()) {
                continue;
            }

            $options = $definition->getArguments()['index_4'] ?? null;
            $hasher = str_replace(self::AUTHENTICATOR, self::HASHER, $id);

            if (!\is_array($options) || LoginLinkController::CHECK !== ($options['check_route'] ?? null) || !$container->hasDefinition($hasher)) {
                continue;
            }

            $signatures = $container->getDefinition($hasher);
            $properties = $signatures->getArguments()['index_'.self::PROPERTIES] ?? null;

            if (\is_array($properties) && !\in_array('email', $properties, true)) {
                $signatures->replaceArgument(self::PROPERTIES, [...$properties, 'email']);
            }
        }
    }
}
