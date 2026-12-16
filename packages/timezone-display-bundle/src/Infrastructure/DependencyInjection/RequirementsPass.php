<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferGuard;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container from building, with what to do, when the offer is on and Symfony's CSRF protection is off: its
 * form would otherwise be taken from any site.
 */
final readonly class RequirementsPass implements CompilerPassInterface
{
    public const string TOKEN_MANAGER = 'security.csrf.token_manager';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(OfferGuard::class) && !$container->has(self::TOKEN_MANAGER)) {
            throw new LogicException('phil/timezone-display-bundle checks the form of its time zone offer with Symfony\'s CSRF protection, but "framework.csrf_protection" is false. Set it to true, or set "phil_timezone_display.offer" to false.');
        }
    }
}
