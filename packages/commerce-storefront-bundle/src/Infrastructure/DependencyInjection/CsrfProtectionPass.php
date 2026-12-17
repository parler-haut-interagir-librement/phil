<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontGuard;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container with a message that says what to change when the application turns FrameworkBundle's CSRF
 * protection off: every form of the storefront is checked with Symfony's token manager, which then does not exist.
 */
final readonly class CsrfProtectionPass implements CompilerPassInterface
{
    public const string TOKEN_MANAGER = 'security.csrf.token_manager';

    /**
     * @throws LogicException when the CSRF protection is off
     */
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->has(self::TOKEN_MANAGER)) {
            return;
        }

        throw new LogicException(\sprintf('phil/commerce-storefront-bundle checks its forms with Symfony\'s CSRF protection, but "framework.csrf_protection" is false. Set it to true: the token "%s" is stateless and needs no session.', StorefrontGuard::TOKEN_ID));
    }
}
