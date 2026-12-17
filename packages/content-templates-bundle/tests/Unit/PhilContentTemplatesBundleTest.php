<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Tests\Unit;

use DateTimeZone;
use Phil\ContentTemplates\Contract\TemplateStoreInterface;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplatesSchemaListener;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\DbalTemplateStore;
use Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController;
use Phil\ContentTemplatesBundle\Infrastructure\Http\Pages;
use Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies;
use Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies;
use Phil\ContentTemplatesBundle\PhilContentTemplatesBundle;
use Phil\HelpdeskBundle\PhilHelpdeskBundle;
use Phil\ModerationBundle\Application\Contract\CurrentModerator;
use Phil\ModerationBundle\PhilModerationBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilContentTemplatesBundle::class)]
final class PhilContentTemplatesBundleTest extends TestCase
{
    public function testTheDoctrineStoreAndTheLibrary(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_content_templates.enabled'));
        self::assertSame(DbalTemplateStore::class, (string) $container->getAlias(TemplateStoreInterface::class));
        self::assertTrue($container->getAlias(TemplateStoreInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalTemplateStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(ContentTemplatesSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(ContentTemplatesSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasDefinition(InMemoryTemplateStore::class));

        self::assertEquals([new Reference('clock')], $container->getDefinition(TemplateRenderer::class)->getArguments());
        self::assertTrue($container->getDefinition(TemplateRenderer::class)->isPublic());
        self::assertEquals([new Reference(TemplateStoreInterface::class), new Reference(TemplateRenderer::class)], $container->getDefinition(TemplateLibrary::class)->getArguments());
        self::assertTrue($container->getDefinition(TemplateLibrary::class)->isPublic());

        self::assertFalse($container->hasDefinition(ChooseController::class));
        self::assertFalse($container->hasDefinition(Pages::class));
    }

    public function testAnotherConnection(): void
    {
        $container = $this->load([['store' => 'doctrine', 'connection' => 'content']]);

        self::assertEquals([new Reference('doctrine.dbal.content_connection')], $container->getDefinition(DbalTemplateStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.content_connection')], $container->getDefinition(ContentTemplatesSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'content']], $container->getDefinition(ContentTemplatesSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheStoreInMemory(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryTemplateStore::class, (string) $container->getAlias(TemplateStoreInterface::class));
        self::assertTrue($container->getAlias(TemplateStoreInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryTemplateStore::class));
        self::assertFalse($container->hasDefinition(DbalTemplateStore::class));
        self::assertFalse($container->hasDefinition(ContentTemplatesSchemaListener::class));
    }

    public function testThePageThatPicksATemplate(): void
    {
        $container = $this->load([['chooser' => ['use_route' => 'app_new_page', 'timezone' => 'America/Toronto', 'layout' => 'base.html.twig']]]);

        self::assertEquals([new Reference('twig'), 'base.html.twig'], $container->getDefinition(Pages::class)->getArguments());
        $controller = $container->getDefinition(ChooseController::class);
        self::assertTrue($controller->isPublic());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertEquals([
            new Reference(TemplateLibrary::class),
            new Reference(TemplateRenderer::class),
            new Reference('security.authorization_checker'),
            new Reference(Pages::class),
            new Reference('router'),
            'app_new_page',
            'America/Toronto',
        ], $controller->getArguments());

        $defaults = $this->load([['chooser' => true]]);
        self::assertEquals([new Reference('twig'), '@PhilContentTemplates/layout.html.twig'], $defaults->getDefinition(Pages::class)->getArguments());
        self::assertSame([null, 'UTC'], \array_slice($defaults->getDefinition(ChooseController::class)->getArguments(), 5));
    }

    public function testTheRepliesOfTheHelpDeskAndOfTheModerationWhenTheirBundlesAreRegistered(): void
    {
        $container = $this->load([['replies' => ['timezone' => 'America/Toronto']]], [PhilHelpdeskBundle::class, PhilModerationBundle::class]);
        $timezone = new Definition(DateTimeZone::class, ['America/Toronto']);

        $helpdesk = $container->getDefinition(TemplateCannedReplies::class);
        self::assertTrue($helpdesk->isPublic());
        self::assertEquals([new Reference(TemplateLibrary::class), $timezone], $helpdesk->getArguments());

        $moderation = $container->getDefinition(TemplateModerationReplies::class);
        self::assertTrue($moderation->isPublic());
        self::assertEquals([new Reference(TemplateLibrary::class), new Reference(CurrentModerator::class), $timezone], $moderation->getArguments());
    }

    public function testTheRepliesInUtcByDefault(): void
    {
        $container = $this->load([]);
        $utc = new Definition(DateTimeZone::class, ['UTC']);

        self::assertEquals($utc, $container->getDefinition(TemplateCannedReplies::class)->getArgument(1));
        self::assertEquals($utc, $container->getDefinition(TemplateModerationReplies::class)->getArgument(2));
    }

    public function testNoReplyWithoutTheirBundles(): void
    {
        $container = $this->load([], []);

        self::assertFalse($container->hasDefinition(TemplateCannedReplies::class));
        self::assertFalse($container->hasDefinition(TemplateModerationReplies::class));

        $helpdeskOnly = $this->load([], [PhilHelpdeskBundle::class]);
        self::assertTrue($helpdeskOnly->hasDefinition(TemplateCannedReplies::class));
        self::assertFalse($helpdeskOnly->hasDefinition(TemplateModerationReplies::class));

        $moderationOnly = $this->load([], [PhilModerationBundle::class]);
        self::assertFalse($moderationOnly->hasDefinition(TemplateCannedReplies::class));
        self::assertTrue($moderationOnly->hasDefinition(TemplateModerationReplies::class));
    }

    public function testAnUnknownTimezoneIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([['replies' => ['timezone' => 'Mars/Olympus']]]);
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false, 'chooser' => true]]);

        self::assertFalse($container->getParameter('phil_content_templates.enabled'));
        self::assertFalse($container->hasDefinition(TemplateLibrary::class));
        self::assertFalse($container->hasAlias(TemplateStoreInterface::class));
        self::assertFalse($container->hasDefinition(ChooseController::class));
        self::assertFalse($container->hasDefinition(TemplateCannedReplies::class));
        self::assertFalse($container->hasDefinition(TemplateModerationReplies::class));
    }

    public function testAnUnknownStoreIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([['store' => 'redis']]);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_content_templates', $this->extension()->getAlias());
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param ?list<class-string>        $bundles the bundles of the kernel, none listed when null
     */
    private function load(array $configs, ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles', array_combine($bundles, $bundles));
        }
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilContentTemplatesBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
