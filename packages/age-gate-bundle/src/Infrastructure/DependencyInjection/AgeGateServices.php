<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Infrastructure\DependencyInjection;

use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeDeclarations;
use Phil\AgeGate\AgeSignalStore;
use Phil\AgeGateBundle\Application\AgeCheck;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationController;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationGuard;
use Phil\AgeGateBundle\Infrastructure\Security\AgeGateVoter;
use Phil\AgeGateBundle\Infrastructure\Session\SessionAgeSignalStore;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateExtension;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateFormExtension;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The bundle's services: the site's brackets, the visitor's signal in the session or the application's store, the
 * check they make together and its voter, then the form and the Twig functions only when what they need is there.
 *
 * @phpstan-type Config array{
 *     thresholds: non-empty-list<int>,
 *     store: ?string,
 *     form: array{enabled: bool},
 * }
 */
final class AgeGateServices
{
    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $container->register(AgeBrackets::class, AgeBrackets::class)->setArguments($config['thresholds']);

        if (null === $config['store']) {
            $container->register(SessionAgeSignalStore::class, SessionAgeSignalStore::class)->setArguments([new Reference('request_stack')]);
        }

        $container->setAlias(AgeSignalStore::class, $config['store'] ?? SessionAgeSignalStore::class);
        // Without a clock of its own, Symfony's Clock follows the global clock, which a test may set.
        $container->register(AgeDeclarations::class, AgeDeclarations::class)
            ->setArguments([new Reference(AgeBrackets::class), new Reference(AgeSignalStore::class), new Definition(Clock::class)])
            ->setPublic(true);
        $container->register(AgeCheck::class, AgeCheck::class)
            ->setArguments([new Reference(AgeBrackets::class), new Reference(AgeDeclarations::class)])
            ->setPublic(true);
        $container->register(AgeGateVoter::class, AgeGateVoter::class)
            ->setArguments([new Reference(AgeCheck::class)])
            ->addTag('security.voter');

        if ($config['form']['enabled']) {
            $container->register(DeclarationGuard::class, DeclarationGuard::class)->setArguments([new Reference(RequirementsPass::TOKEN_MANAGER)]);
            $container->register(DeclarationController::class, DeclarationController::class)
                ->setArguments([new Reference(AgeCheck::class), new Reference(DeclarationGuard::class)])
                ->addTag('controller.service_arguments')
                ->setPublic(true);
        }

        if (self::has($container, 'twig', 'TwigBundle')) {
            self::twig($container, $config['form']['enabled']);
        }
    }

    private static function twig(ContainerBuilder $container, bool $form): void
    {
        $check = new Reference(AgeCheck::class);
        $container->register(AgeGateExtension::class, AgeGateExtension::class)
            ->setArguments([$check])
            ->addTag('twig.attribute_extension')
            ->addTag('twig.runtime');

        if ($form) {
            $container->register(AgeGateFormExtension::class, AgeGateFormExtension::class)
                ->setArguments([$check, new Reference(DeclarationGuard::class), new Reference('router'), new Reference('request_stack')])
                ->addTag('twig.attribute_extension')
                ->addTag('twig.runtime');
        }
    }

    /**
     * Whether the application has a bundle: its extension, in a container that has them all, else its name among the
     * kernel's bundles, which is all an extension sees of the others while it loads.
     */
    private static function has(ContainerBuilder $container, string $extension, string $bundle): bool
    {
        if ($container->hasExtension($extension)) {
            return true;
        }

        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
