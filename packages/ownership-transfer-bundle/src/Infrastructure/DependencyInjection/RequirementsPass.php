<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container from building, with what to do, when the application gave no owner registry — the library never
 * keeps ownership itself —, or when the pages are on and Symfony's CSRF protection or Security is off: the forms would
 * otherwise be taken from any site, and the pages would know nobody.
 */
final readonly class RequirementsPass implements CompilerPassInterface
{
    public const string TOKEN_MANAGER = 'security.csrf.token_manager';

    public const string AUTHORIZATION = 'security.authorization_checker';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->has(OwnerRegistryInterface::class)) {
            throw new LogicException(\sprintf('phil/ownership-transfer-bundle asks the application who owns a resource: set "phil_ownership_transfer.owners" to the service implementing %s, or alias that interface to it.', OwnerRegistryInterface::class));
        }

        if (!$container->hasDefinition(TransferGuard::class)) {
            return;
        }

        if (!$container->has(self::TOKEN_MANAGER)) {
            throw new LogicException('phil/ownership-transfer-bundle checks its forms with Symfony\'s CSRF protection, but "framework.csrf_protection" is false. Set it to true, or set "phil_ownership_transfer.pages" to false.');
        }

        if (!$container->has(self::AUTHORIZATION)) {
            throw new LogicException('phil/ownership-transfer-bundle asks Symfony Security who uses its pages and how recently they signed in: install symfony/security-bundle and configure a firewall, or set "phil_ownership_transfer.pages" to false.');
        }
    }
}
