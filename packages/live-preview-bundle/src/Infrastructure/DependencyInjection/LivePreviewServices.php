<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\DependencyInjection;

use LogicException;
use Phil\AccessibilityCheck\AccessibilityChecker;
use Phil\LivePreviewBundle\Application\Contract\PreviewAccess;
use Phil\LivePreviewBundle\Application\Contract\PreviewCheck;
use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\PageChecks;
use Phil\LivePreviewBundle\Application\PreviewMarkers;
use Phil\LivePreviewBundle\Application\Previews;
use Phil\LivePreviewBundle\Application\PreviewTargets;
use Phil\LivePreviewBundle\Infrastructure\Check\AccessibilityPreviewCheck;
use Phil\LivePreviewBundle\Infrastructure\Check\TitlePreviewCheck;
use Phil\LivePreviewBundle\Infrastructure\Http\FrameController;
use Phil\LivePreviewBundle\Infrastructure\Http\PreviewController;
use Phil\LivePreviewBundle\Infrastructure\Security\SecurityPreviewAccess;
use Phil\LivePreviewBundle\Infrastructure\Twig\LivePreviewExtension;
use Phil\LivePreviewBundle\Infrastructure\Twig\PreviewPanel;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The bundle's services: the targets and checks of the application, the access to the previews, the two controllers
 * and the Twig functions.
 *
 * @phpstan-import-type Devices from PreviewPanel
 *
 * @phpstan-type LivePreviewConfig array{enabled: bool, attribute: string, debounce: int, max_bytes: int, max_fields: int, devices: Devices, checks: array{accessibility: bool, title: array{enabled: bool, min: int, max: int}}}
 */
final class LivePreviewServices
{
    public const string TARGET_TAG = 'phil_live_preview.target';

    public const string CHECK_TAG = 'phil_live_preview.check';

    /** The checker of the panel, apart from the application's own; an application redefines it to give it a policy. */
    public const string ACCESSIBILITY_CHECKER = 'phil_live_preview.accessibility_checker';

    private function __construct()
    {
    }

    /**
     * @param LivePreviewConfig $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $container->registerForAutoconfiguration(PreviewTarget::class)->addTag(self::TARGET_TAG);
        $container->registerForAutoconfiguration(PreviewCheck::class)->addTag(self::CHECK_TAG);

        $container->register(PreviewMarkers::class, PreviewMarkers::class);
        $container->register(PreviewTargets::class, PreviewTargets::class)
            ->setArguments([new TaggedIteratorArgument(self::TARGET_TAG)]);
        $container->register(SecurityPreviewAccess::class, SecurityPreviewAccess::class)
            ->setArguments([new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE), $config['attribute']]);
        $container->setAlias(PreviewAccess::class, SecurityPreviewAccess::class);
        $container->register(PageChecks::class, PageChecks::class)
            ->setArguments([
                new TaggedIteratorArgument(self::CHECK_TAG),
                new Reference('translator'),
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->addTag('monolog.logger', ['channel' => 'phil_live_preview']);
        $container->register(Previews::class, Previews::class)
            ->setArguments([
                new Reference(PreviewTargets::class),
                new Reference(PreviewAccess::class),
                new Reference(PreviewMarkers::class),
                new Reference(PageChecks::class),
            ]);

        self::checks($container, $config['checks']);

        $container->register(FrameController::class, FrameController::class)
            ->addTag('controller.service_arguments')
            ->setPublic(true);
        $container->register(PreviewController::class, PreviewController::class)
            ->setArguments([new Reference(Previews::class), $config['max_bytes'], $config['max_fields']])
            ->addTag('controller.service_arguments')
            ->setPublic(true);
        $container->register(PreviewPanel::class, PreviewPanel::class)
            ->setArguments([
                new Reference(PreviewTargets::class),
                new Reference('router'),
                new Reference('translator'),
                $config['devices'],
                $config['debounce'],
            ])
            ->addTag('twig.runtime');
        $container->register(LivePreviewExtension::class, LivePreviewExtension::class)
            ->setArguments([new Reference(PreviewMarkers::class)])
            ->addTag('twig.extension');
    }

    /**
     * @param array{accessibility: bool, title: array{enabled: bool, min: int, max: int}} $checks
     */
    private static function checks(ContainerBuilder $container, array $checks): void
    {
        if ($checks['accessibility']) {
            if (!class_exists(AccessibilityChecker::class)) {
                throw new LogicException('The option "phil_live_preview.checks.accessibility" needs phil/accessibility-check. Try running "composer require phil/accessibility-check".');
            }

            $container->register(self::ACCESSIBILITY_CHECKER, AccessibilityChecker::class);
            $container->register(AccessibilityPreviewCheck::class, AccessibilityPreviewCheck::class)
                ->setArguments([new Reference(self::ACCESSIBILITY_CHECKER), new Reference('translator')])
                ->addTag(self::CHECK_TAG);
        }

        if ($checks['title']['enabled']) {
            $container->register(TitlePreviewCheck::class, TitlePreviewCheck::class)
                ->setArguments([new Reference('translator'), $checks['title']['min'], $checks['title']['max']])
                ->addTag(self::CHECK_TAG);
        }
    }
}
