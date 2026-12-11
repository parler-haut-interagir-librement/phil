<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\AssessmentBundle\Infrastructure\Http\AssessmentGuard;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container from building when the bundle's pages are on and Symfony's CSRF protection or Security is off:
 * the forms would otherwise be taken from any site, and the pages would know nobody.
 */
final readonly class CsrfProtectionPass implements CompilerPassInterface
{
    public const string TOKEN_MANAGER = 'security.csrf.token_manager';

    public const string AUTHORIZATION = 'security.authorization_checker';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(AssessmentGuard::class)) {
            return;
        }

        if (!$container->has(self::TOKEN_MANAGER)) {
            throw new LogicException('phil/assessment-bundle checks its forms with Symfony\'s CSRF protection, but "framework.csrf_protection" is false. Set it to true.');
        }

        if (!$container->has(self::AUTHORIZATION)) {
            throw new LogicException('phil/assessment-bundle checks who takes, marks and manages its assessments with Symfony Security: install symfony/security-bundle and configure a firewall, or set "phil_assessment.pages" to false.');
        }
    }
}
