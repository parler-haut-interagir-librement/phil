<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Tests\Unit;

use Phil\ContentTemplates\Contract\TemplateStoreInterface;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplatesSchemaListener;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\DbalTemplateStore;
use Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController;
use Phil\ContentTemplatesBundle\Infrastructure\Http\Pages;
use Phil\ContentTemplatesBundle\PhilContentTemplatesBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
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

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false, 'chooser' => true]]);

        self::assertFalse($container->getParameter('phil_content_templates.enabled'));
        self::assertFalse($container->hasDefinition(TemplateLibrary::class));
        self::assertFalse($container->hasAlias(TemplateStoreInterface::class));
        self::assertFalse($container->hasDefinition(ChooseController::class));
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
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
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
