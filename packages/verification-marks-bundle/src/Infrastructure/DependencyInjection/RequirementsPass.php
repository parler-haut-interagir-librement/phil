<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksGuard;
use Phil\VerificationMarksBundle\Infrastructure\WellKnown\ProofFileDocument;
use Phil\WellKnownBundle\Infrastructure\Http\WellKnownController;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container from building, with what to do, when the pages are on and Symfony's CSRF protection or Security is
 * off: the forms would otherwise be taken from any site, and the pages would know nobody. So does a proof file to serve
 * without phil/well-known-bundle registered, which would leave it without a route.
 */
final readonly class RequirementsPass implements CompilerPassInterface
{
    public const string TOKEN_MANAGER = 'security.csrf.token_manager';

    public const string TOKEN_STORAGE = 'security.token_storage';

    public const string AUTHORIZATION_CHECKER = 'security.authorization_checker';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(ProofFileDocument::class) && !$container->hasDefinition(WellKnownController::class)) {
            throw new LogicException('phil/verification-marks-bundle serves the file of "phil_verification_marks.well_known" through phil/well-known-bundle: register PhilWellKnownBundle, or set "phil_verification_marks.well_known" to false.');
        }

        if (!$container->hasDefinition(MarksGuard::class)) {
            return;
        }

        if (!$container->has(self::TOKEN_MANAGER)) {
            throw new LogicException('phil/verification-marks-bundle checks its forms with Symfony\'s CSRF protection, but "framework.csrf_protection" is false. Set it to true, or set "phil_verification_marks.pages" to false.');
        }

        if (!$container->has(self::TOKEN_STORAGE)) {
            throw new LogicException('phil/verification-marks-bundle asks Symfony Security who uses its pages: install symfony/security-bundle and configure a firewall, or set "phil_verification_marks.pages" to false.');
        }
    }
}
