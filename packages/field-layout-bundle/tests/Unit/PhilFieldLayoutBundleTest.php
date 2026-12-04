<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit;

use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\AttributeLayoutReader;
use Phil\FieldLayout\LayoutJudge;
use Phil\FieldLayoutBundle\Application\BrowserRules;
use Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface;
use Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface;
use Phil\FieldLayoutBundle\Application\LayoutContext;
use Phil\FieldLayoutBundle\Application\Layouts;
use Phil\FieldLayoutBundle\Infrastructure\Console\LintLayoutsCommand;
use Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType;
use Phil\FieldLayoutBundle\Infrastructure\Layout\ClassLayoutSource;
use Phil\FieldLayoutBundle\Infrastructure\Layout\FileLayoutSource;
use Phil\FieldLayoutBundle\Infrastructure\Security\SecurityContextProvider;
use Phil\FieldLayoutBundle\PhilFieldLayoutBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilFieldLayoutBundle::class)]
final class PhilFieldLayoutBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_field_layout', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame([[], FileLayoutSource::DEFAULT_MAX_BYTES, ArrayLayoutReader::class, 'cache.system'], array_map(static fn (mixed $argument): mixed => $argument instanceof Reference ? (string) $argument : $argument, $container->getDefinition(FileLayoutSource::class)->getArguments()));
        self::assertSame([ArrayLayoutReader::class], $this->ids($container->getDefinition(AttributeLayoutReader::class)->getArguments()));
        self::assertSame([Layouts::class, LayoutContext::class, LayoutJudge::class, BrowserRules::class], $this->ids($container->getDefinition(FieldLayoutType::class)->getArguments()));
        self::assertSame([Layouts::class], $this->ids($container->getDefinition(LintLayoutsCommand::class)->getArguments()));
        self::assertSame([ArrayLayoutReader::class, AttributeLayoutReader::class], $this->ids([$container->getDefinition(FileLayoutSource::class)->getArgument(2), $container->getDefinition(ClassLayoutSource::class)->getArgument(1)]));
        self::assertTrue($container->hasDefinition(LayoutJudge::class));
        self::assertTrue($container->hasDefinition(BrowserRules::class));

        $providers = $container->getDefinition(LayoutContext::class)->getArgument(0);
        self::assertInstanceOf(TaggedIteratorArgument::class, $providers);
        self::assertSame(PhilFieldLayoutBundle::PROVIDER_TAG, $providers->getTag());
        self::assertSame([], $container->getDefinition(ClassLayoutSource::class)->getArgument(0));
        self::assertSame([], $container->getDefinition(SecurityContextProvider::class)->getArgument(0));
        self::assertSame(['security.authorization_checker'], $this->ids([$container->getDefinition(SecurityContextProvider::class)->getArgument(1)]));
        self::assertSame([['method' => 'reset']], $container->getDefinition(Layouts::class)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(FieldLayoutType::class)->hasTag('form.type'));
        self::assertTrue($container->getDefinition(LintLayoutsCommand::class)->hasTag('console.command'));
        self::assertTrue($container->getDefinition(FileLayoutSource::class)->hasTag(PhilFieldLayoutBundle::SOURCE_TAG));
        self::assertTrue($container->getDefinition(ClassLayoutSource::class)->hasTag(PhilFieldLayoutBundle::SOURCE_TAG));
        self::assertTrue($container->getDefinition(SecurityContextProvider::class)->hasTag(PhilFieldLayoutBundle::PROVIDER_TAG));

        $sources = $container->getDefinition(Layouts::class)->getArgument(0);
        self::assertInstanceOf(TaggedIteratorArgument::class, $sources);
        self::assertSame(PhilFieldLayoutBundle::SOURCE_TAG, $sources->getTag());

        $autoconfigured = $container->getAutoconfiguredInstanceof();
        self::assertSame([PhilFieldLayoutBundle::SOURCE_TAG => [[]]], $autoconfigured[LayoutSourceInterface::class]->getTags());
        self::assertSame([PhilFieldLayoutBundle::PROVIDER_TAG => [[]]], $autoconfigured[ContextProviderInterface::class]->getTags());
    }

    public function testTheLayoutsFilesClassesAndPermissions(): void
    {
        $container = $this->load([[
            'layouts' => [
                'course' => '/layouts/course.yaml',
                'session.v2' => ['file' => '/layouts/session.json'],
                'learner' => ['class' => 'App\Learner', 'context' => ['is_staff']],
            ],
            'permissions' => ['is_staff' => 'ROLE_ADMIN'],
            'max_definition_bytes' => 64,
        ]]);

        self::assertSame(['course' => '/layouts/course.yaml', 'session.v2' => '/layouts/session.json'], $container->getDefinition(FileLayoutSource::class)->getArgument(0));
        self::assertSame(64, $container->getDefinition(FileLayoutSource::class)->getArgument(1));
        self::assertSame(['learner' => ['class' => 'App\Learner', 'context' => ['is_staff']]], $container->getDefinition(ClassLayoutSource::class)->getArgument(0));
        self::assertSame(['is_staff' => 'ROLE_ADMIN'], $container->getDefinition(SecurityContextProvider::class)->getArgument(0));
    }

    public function testTheReadersAndTheRulesAreServices(): void
    {
        $container = $this->load([[]]);

        self::assertTrue($container->hasDefinition(ArrayLayoutReader::class));
        self::assertTrue($container->hasDefinition(BrowserRules::class));
    }

    public function testAFileIsAString(): void
    {
        $container = $this->load([['layouts' => ['course' => ['file' => 5]]]]);

        self::assertSame(['course' => '5'], $container->getDefinition(FileLayoutSource::class)->getArgument(0));
    }

    public function testTheCachePool(): void
    {
        $pool = $this->load([['cache' => 'cache.app']])->getDefinition(FileLayoutSource::class)->getArgument(3);
        self::assertInstanceOf(Reference::class, $pool);
        self::assertSame('cache.app', (string) $pool);
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $pool->getInvalidBehavior());

        self::assertNull($this->load([['cache' => null]])->getDefinition(FileLayoutSource::class)->getArgument(3));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'a name out of shape' => [['layouts' => ['Course' => '/a.yaml']], 'A layout name is a lowercase letter'];
        yield 'a name too long' => [['layouts' => [str_repeat('a', 65) => '/a.yaml']], 'A layout name is a lowercase letter'];
        yield 'neither file nor class' => [['layouts' => ['course' => ['context' => []]]], 'A layout is a "file", or a "class"'];
        yield 'both file and class' => [['layouts' => ['course' => ['file' => '/a.yaml', 'class' => 'App\A']]], 'A layout is a "file", or a "class"'];
        yield 'a file with a context' => [['layouts' => ['course' => ['file' => '/a.yaml', 'context' => ['is_staff']]]], 'A layout is a "file", or a "class"'];
        yield 'an empty permission' => [['permissions' => ['is_staff' => '']], 'cannot contain an empty value'];
        yield 'a limit too small' => [['max_definition_bytes' => 63], 'max_definition_bytes'];
        yield 'a limit too large' => [['max_definition_bytes' => 64_000_001], 'max_definition_bytes'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testAConfigurationRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheLargestNameAndLimits(): void
    {
        $container = $this->load([['layouts' => [str_repeat('a', 64) => '/a.yaml'], 'max_definition_bytes' => 64_000_000]]);

        self::assertSame(64_000_000, $container->getDefinition(FileLayoutSource::class)->getArgument(1));
    }

    public function testTheFormThemeIsAddedToTwig(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class implements ExtensionInterface {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getNamespace(): string
            {
                return '';
            }

            public function getXsdValidationBasePath(): false
            {
                return false;
            }

            public function getAlias(): string
            {
                return 'twig';
            }
        });

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([['form_themes' => [PhilFieldLayoutBundle::FORM_THEME]]], $container->getExtensionConfig('twig'));
    }

    public function testNoThemeWithoutTwig(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('twig'));
    }

    /**
     * @param array<array-key, mixed> $arguments
     *
     * @return list<string>
     */
    private function ids(array $arguments): array
    {
        return array_values(array_map(static fn (mixed $argument): string => $argument instanceof Reference ? (string) $argument : get_debug_type($argument), $arguments));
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
        $extension = new PhilFieldLayoutBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
