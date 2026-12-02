<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit;

use Override;
use Phil\GlossaryBundle\Application\Contract\TermSourceInterface;
use Phil\GlossaryBundle\Application\Contract\TermUrlsInterface;
use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Application\Terms;
use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Infrastructure\Console\AuditCommand;
use Phil\GlossaryBundle\Infrastructure\Doctrine\DoctrineTermRepository;
use Phil\GlossaryBundle\Infrastructure\Doctrine\ForgetChangedTerms;
use Phil\GlossaryBundle\Infrastructure\Doctrine\TablePrefixListener;
use Phil\GlossaryBundle\Infrastructure\Memory\InMemoryTermRepository;
use Phil\GlossaryBundle\Infrastructure\Repository\RepositoryTermSource;
use Phil\GlossaryBundle\Infrastructure\Routing\NoTermUrls;
use Phil\GlossaryBundle\Infrastructure\Routing\RouteTermUrls;
use Phil\GlossaryBundle\Integration\Twig\GlossaryExtension;
use Phil\GlossaryBundle\PhilGlossaryBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(PhilGlossaryBundle::class)]
final class PhilGlossaryBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_glossary', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineTermRepository::class, (string) $container->getAlias(TermRepositoryInterface::class));
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineTermRepository::class)->getArguments());
        self::assertSame(['phil_glossary'], $container->getDefinition(TablePrefixListener::class)->getArguments());
        self::assertSame([['event' => 'loadClassMetadata']], $container->getDefinition(TablePrefixListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(
            ['postPersist', 'postUpdate', 'postRemove'],
            array_column($container->getDefinition(ForgetChangedTerms::class)->getTag('doctrine.orm.entity_listener'), 'event'),
        );
        self::assertSame(['default', 'default', 'default'], array_column($container->getDefinition(ForgetChangedTerms::class)->getTag('doctrine.orm.entity_listener'), 'entity_manager'));
        self::assertEquals([new Reference(TermRepositoryInterface::class)], $container->getDefinition(RepositoryTermSource::class)->getArguments());
        self::assertEquals(new Reference('cache.app'), $container->getDefinition(Glossary::class)->getArgument(5));
        self::assertSame(3600, $container->getDefinition(Glossary::class)->getArgument(6));
        self::assertSame(RepositoryTermSource::class, (string) $container->getAlias(TermSourceInterface::class));
        self::assertSame(NoTermUrls::class, (string) $container->getAlias(TermUrlsInterface::class));
        self::assertEquals(
            [new Reference(TermUrlsInterface::class), true, GlossaryLinker::MAX_LINKS, GlossaryLinker::MAX_LENGTH, GlossaryLinker::SKIPPED],
            $container->getDefinition(GlossaryLinker::class)->getArguments(),
        );
        self::assertEquals([GlossaryLinker::MAX_LENGTH, SpellingCheck::SKIPPED], $container->getDefinition(SpellingCheck::class)->getArguments());
        self::assertSame('default', $container->getDefinition(Glossary::class)->getArgument(4));
        self::assertSame([['method' => 'reset']], $container->getDefinition(Glossary::class)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(Glossary::class)->isPublic());
        self::assertSame('%kernel.default_locale%', $container->getDefinition(GlossaryExtension::class)->getArgument(1));
        self::assertTrue($container->getDefinition(GlossaryExtension::class)->hasTag('kernel.locale_aware'));
    }

    public function testEverythingConfigured(): void
    {
        $container = $this->load([[
            'entity_manager' => 'words',
            'table_prefix' => 'app_words',
            'source' => 'app.terms',
            'default_glossary' => 'rules',
            'default_locale' => 'fr',
            'page' => ['route' => 'app_glossary', 'locale_parameter' => '_locale', 'glossary_parameter' => 'g', 'absolute' => true],
            'linking' => ['first_only' => false, 'max_links' => 7, 'max_length' => 1000, 'skip' => ['Aside', 'figcaption', 'code']],
            'spelling' => ['skip' => ['EM']],
            'cache' => ['pool' => null, 'lifetime' => 60],
        ]]);

        self::assertEquals([new Reference('doctrine.orm.words_entity_manager')], $container->getDefinition(DoctrineTermRepository::class)->getArguments());
        self::assertSame(['app_words'], $container->getDefinition(TablePrefixListener::class)->getArguments());
        self::assertSame(['words', 'words', 'words'], array_column($container->getDefinition(ForgetChangedTerms::class)->getTag('doctrine.orm.entity_listener'), 'entity_manager'));
        self::assertSame('app.terms', (string) $container->getAlias(TermSourceInterface::class));
        self::assertNull($container->getDefinition(Glossary::class)->getArgument(5));
        self::assertSame(60, $container->getDefinition(Glossary::class)->getArgument(6));
        self::assertSame(RouteTermUrls::class, (string) $container->getAlias(TermUrlsInterface::class));
        self::assertEquals([new Reference('router'), 'app_glossary', '_locale', 'g', UrlGeneratorInterface::ABSOLUTE_URL], $container->getDefinition(RouteTermUrls::class)->getArguments());
        self::assertEquals(
            [new Reference(TermUrlsInterface::class), false, 7, 1000, [...GlossaryLinker::SKIPPED, 'aside', 'figcaption']],
            $container->getDefinition(GlossaryLinker::class)->getArguments(),
        );
        self::assertEquals([1000, [...SpellingCheck::SKIPPED, 'em']], $container->getDefinition(SpellingCheck::class)->getArguments());
        self::assertSame('rules', $container->getDefinition(Glossary::class)->getArgument(4));
        self::assertSame('fr', $container->getDefinition(GlossaryExtension::class)->getArgument(1));
    }

    public function testARelativeRoute(): void
    {
        $container = $this->load([['page' => ['route' => 'app_glossary']]]);

        self::assertEquals([new Reference('router'), 'app_glossary', null, null, UrlGeneratorInterface::ABSOLUTE_PATH], $container->getDefinition(RouteTermUrls::class)->getArguments());
    }

    public function testTheApplicationsAddresses(): void
    {
        $container = $this->load([['page' => ['route' => 'ignored'], 'term_urls' => 'app.urls']]);

        self::assertSame('app.urls', (string) $container->getAlias(TermUrlsInterface::class));
        self::assertFalse($container->hasDefinition(RouteTermUrls::class));
    }

    public function testTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryTermRepository::class, (string) $container->getAlias(TermRepositoryInterface::class));
        self::assertFalse($container->hasDefinition(DoctrineTermRepository::class));
        self::assertFalse($container->hasDefinition(TablePrefixListener::class));
        self::assertFalse($container->hasDefinition(ForgetChangedTerms::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refused(): iterable
    {
        yield 'store' => [['store' => 'redis']];
        yield 'table prefix' => [['table_prefix' => 'App']];
        yield 'long table prefix' => [['table_prefix' => 'a'.str_repeat('b', 41)]];
        yield 'default glossary' => [['default_glossary' => 'Rules']];
        yield 'element to skip' => [['linking' => ['skip' => ['<a>']]]];
        yield 'element not to correct' => [['spelling' => ['skip' => ['1q']]]];
        yield 'no links' => [['linking' => ['max_links' => 0]]];
        yield 'too many links' => [['linking' => ['max_links' => 1001]]];
        yield 'too long' => [['linking' => ['max_length' => 10_000_001]]];
        yield 'empty text' => [['linking' => ['max_length' => 0]]];
        yield 'lifetime' => [['cache' => ['lifetime' => 0]]];
        yield 'entity manager' => [['entity_manager' => '']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testARefusedConfiguration(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([$config]);
    }

    public function testTheLimitsOfTheConfiguration(): void
    {
        $container = $this->load([['table_prefix' => 'a'.str_repeat('b', 40), 'default_glossary' => 'a'.str_repeat('b', 63), 'linking' => ['max_links' => 1000, 'max_length' => 10_000_000, 'skip' => ['a'.str_repeat('b', 31)]]]]);

        self::assertSame(1000, $container->getDefinition(GlossaryLinker::class)->getArgument(2));
    }

    public function testTheDoctrineStoreMayBeNamed(): void
    {
        self::assertSame(DoctrineTermRepository::class, (string) $this->load([['store' => 'doctrine']])->getAlias(TermRepositoryInterface::class));
    }

    public function testTheSmallestValuesOfTheConfiguration(): void
    {
        $container = $this->load([['linking' => ['max_links' => 1, 'max_length' => 1], 'cache' => ['lifetime' => 1]]]);

        self::assertSame(1, $container->getDefinition(GlossaryLinker::class)->getArgument(2));
        self::assertSame(1, $container->getDefinition(GlossaryLinker::class)->getArgument(3));
        self::assertSame(1, $container->getDefinition(Glossary::class)->getArgument(6));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refusedWithANewLine(): iterable
    {
        yield 'table prefix' => [['table_prefix' => "app\n"]];
        yield 'default glossary' => [['default_glossary' => "rules\n"]];
        yield 'element to skip' => [['linking' => ['skip' => ["aside\n"]]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusedWithANewLine')]
    public function testAValueEndingWithANewLineIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([$config]);
    }

    public function testTheServicesOfTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertTrue($container->getDefinition(InMemoryTermRepository::class)->isPublic());
        self::assertTrue($container->getAlias(TermRepositoryInterface::class)->isPublic());
    }

    public function testTheListenersOfTheDoctrineStore(): void
    {
        $forget = $this->load([])->getDefinition(ForgetChangedTerms::class);

        self::assertEquals([new Reference(Glossary::class)], $forget->getArguments());
        self::assertSame([true, true, true], array_column($forget->getTag('doctrine.orm.entity_listener'), 'lazy'));
    }

    public function testTheServicesWithoutAnAddress(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->hasDefinition(NoTermUrls::class));
        self::assertTrue($container->getAlias(TermUrlsInterface::class)->isPublic());
    }

    public function testTheElementsToSkipAreLowercasedAndKeptOnce(): void
    {
        $container = $this->load([['linking' => ['skip' => ['code', 'Aside']], 'spelling' => ['skip' => ['CODE', 'em']]]]);

        self::assertSame([...GlossaryLinker::SKIPPED, 'aside'], $container->getDefinition(GlossaryLinker::class)->getArgument(4));
        self::assertSame([...SpellingCheck::SKIPPED, 'em'], $container->getDefinition(SpellingCheck::class)->getArgument(1));
    }

    public function testTheServicesOfTheTermsAndTheAudit(): void
    {
        $container = $this->load([]);

        self::assertSame(Clock::class, $container->getDefinition('phil_glossary.clock')->getClass());
        self::assertEquals(
            [new Reference(TermRepositoryInterface::class), new Reference(Glossary::class), new Reference('phil_glossary.clock')],
            $container->getDefinition(Terms::class)->getArguments(),
        );
        self::assertTrue($container->getDefinition(Terms::class)->isPublic());
        self::assertEquals([new Reference(Glossary::class)], $container->getDefinition(AuditCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(AuditCommand::class)->hasTag('console.command'));
    }

    public function testTheMappingIsGivenToDoctrine(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            #[Override]
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            #[Override]
            public function getAlias(): string
            {
                return 'doctrine';
            }
        });
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilGlossaryBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\GlossaryBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testNoMappingWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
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
        $extension = new PhilGlossaryBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
