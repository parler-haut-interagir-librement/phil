<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationGuard;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container from building, with what to do, when the form is on and Symfony's CSRF protection is off: any
 * site could otherwise answer it for the visitor.
 */
final readonly class RequirementsPass implements CompilerPassInterface
{
    public const string TOKEN_MANAGER = 'security.csrf.token_manager';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(DeclarationGuard::class) && !$container->has(self::TOKEN_MANAGER)) {
            throw new LogicException('phil/age-gate-bundle checks its age form with Symfony\'s CSRF protection, but "framework.csrf_protection" is false. Set it to true, or set "phil_age_gate.form" to false.');
        }
    }
}
