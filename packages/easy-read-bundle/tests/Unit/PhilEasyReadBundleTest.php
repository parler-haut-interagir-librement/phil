<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\EasyRead\Audience;
use Phil\EasyRead\Checker;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\Contract\EasyReadStoreInterface;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\InMemoryEasyReadStore;
use Phil\EasyRead\Level;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Status;
use Phil\EasyReadBundle\Infrastructure\Doctrine\DbalEasyReadStore;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadSchemaListener;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadTables;
use Phil\EasyReadBundle\Infrastructure\Form\DraftType;
use Phil\EasyReadBundle\Infrastructure\Form\JustificationsType;
use Phil\EasyReadBundle\Infrastructure\Form\ReviewType;
use Phil\EasyReadBundle\Infrastructure\Form\ReviseType;
use Phil\EasyReadBundle\Infrastructure\Privacy\EasyReadPrivacy;
use Phil\EasyReadBundle\Infrastructure\Twig\EasyReadExtension;
use Phil\EasyReadBundle\PhilEasyReadBundle;
use Phil\EasyReadBundle\Tests\Unit\Fixture\EveryWordRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilEasyReadBundle::class)]
final class PhilEasyReadBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_easy_read', $this->extension()->getAlias());
    }

    public function testADisabledBundleRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_easy_read.enabled'));
        self::assertFalse($container->hasDefinition(EasyRead::class));
        self::assertFalse($container->hasDefinition(Checker::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_easy_read.enabled'));
        self::assertSame(DbalEasyReadStore::class, (string) $container->getAlias(EasyReadStoreInterface::class));
        self::assertTrue($container->getAlias(EasyReadStoreInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), 'phil_easy_read_'], $container->getDefinition(DbalEasyReadStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), 'phil_easy_read_'], $container->getDefinition(EasyReadSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(EasyReadSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_easy_read.clock')->getFactory());
        self::assertEquals([
            new Reference(EasyReadStoreInterface::class),
            new Reference('phil_easy_read.clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(Checker::class),
            1,
        ], $container->getDefinition(EasyRead::class)->getArguments());
        self::assertTrue($container->getDefinition(EasyRead::class)->isPublic());
        self::assertTrue($container->getDefinition(Checker::class)->isPublic());
        self::assertEquals([new Reference(EasyRead::class), null], $container->getDefinition(EasyReadExtension::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(EasyReadExtension::class)->getTag('twig.attribute_extension'));
        self::assertSame([[]], $container->getDefinition(EasyReadExtension::class)->getTag('twig.runtime'));
        $translator = new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        self::assertEquals([['fr', 'en'], $translator], $container->getDefinition(DraftType::class)->getArguments());

        foreach ([DraftType::class, ReviseType::class, JustificationsType::class, ReviewType::class] as $type) {
            self::assertSame([[]], $container->getDefinition($type)->getTag('form.type'), $type);
        }

        foreach ([ReviseType::class, JustificationsType::class, ReviewType::class] as $type) {
            self::assertEquals([$translator], $container->getDefinition($type)->getArguments(), $type);
        }

        self::assertEquals([new Reference(EasyRead::class), 'phil_easy_read_'], $container->getDefinition(EasyReadPrivacy::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(EasyReadPrivacy::class)->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $container->getDefinition(EasyReadPrivacy::class)->getTag('phil_privacy.eraser'));
    }

    public function testTheDefaultRulesLeaveThePassiveVoiceOut(): void
    {
        self::assertSame(['sentence-length', 'paragraph-length', 'long-words', 'capitals', 'numbers-as-words', 'special-characters'], $this->checker([])->ruleIds());
    }

    public function testTheRulesAreChosenAndTheirLimitsSetInTheConfiguration(): void
    {
        $checker = $this->checker([
            'sentence_length' => ['plain_language' => 4, 'easy_read' => 3],
            'paragraph_length' => false,
            'long_words' => ['enabled' => false],
            'passive_voice' => true,
            'capitals' => false,
            'numbers_as_words' => false,
            'special_characters' => false,
            'custom' => ['app.every_word'],
        ], static function (ContainerBuilder $container): void {
            $container->register('app.every_word', EveryWordRule::class);
        });

        self::assertSame(['sentence-length', 'passive-voice', 'every-word'], $checker->ruleIds());
        self::assertSame(['sentence-length', 'passive-voice', 'every-word'], $checker->check('Le formulaire est envoyé ce soir.', Level::PlainLanguage, 'fr')->rules());
        self::assertSame(['every-word'], $checker->check('Un deux trois.', Level::EasyRead, 'fr')->rules());
        self::assertSame(['sentence-length', 'every-word'], $checker->check('Un deux trois quatre.', Level::EasyRead, 'fr')->rules());
        self::assertSame(['every-word'], $checker->check('Un deux trois quatre.', Level::PlainLanguage, 'fr')->rules());
    }

    public function testTheMeasuresKeepTheirDefaultLimits(): void
    {
        $checker = $this->checker(['capitals' => false, 'numbers_as_words' => false, 'special_characters' => false]);

        self::assertSame([], $checker->check(implode(' ', array_fill(0, 25, 'mot')).'.', Level::PlainLanguage, 'fr')->rules());
        self::assertSame(['sentence-length'], $checker->check(implode(' ', array_fill(0, 26, 'mot')).'.', Level::PlainLanguage, 'fr')->rules());
        self::assertSame(['sentence-length'], $checker->check(implode(' ', array_fill(0, 16, 'mot')).'.', Level::EasyRead, 'fr')->rules());
        self::assertSame([], $checker->check(str_repeat("Un.\n", 6), Level::PlainLanguage, 'fr')->rules());
        self::assertSame(['paragraph-length'], $checker->check(str_repeat("Un.\n", 7), Level::PlainLanguage, 'fr')->rules());
        self::assertSame(['paragraph-length'], $checker->check(str_repeat("Un.\n", 6), Level::EasyRead, 'fr')->rules());
        self::assertSame([], $checker->check(str_repeat('a', 15).'.', Level::PlainLanguage, 'fr')->rules());
        self::assertSame(['long-words'], $checker->check(str_repeat('a', 16).'.', Level::PlainLanguage, 'fr')->rules());
        self::assertSame(['long-words'], $checker->check(str_repeat('a', 13).'.', Level::EasyRead, 'fr')->rules());
    }

    public function testTheSmallestLimitsAndOneApprovalOfReadersAreAccepted(): void
    {
        $container = $this->load([['store' => 'doctrine', 'panel_approvals' => 1]]);

        self::assertSame(DbalEasyReadStore::class, (string) $container->getAlias(EasyReadStoreInterface::class));
        self::assertSame(1, $container->getDefinition(EasyRead::class)->getArgument(4));

        $checker = $this->checker([
            'sentence_length' => ['plain_language' => 1, 'easy_read' => 1],
            'paragraph_length' => false,
            'long_words' => false,
            'capitals' => false,
            'numbers_as_words' => false,
            'special_characters' => false,
        ]);

        self::assertSame([], $checker->check('Lisez.', Level::EasyRead, 'fr')->rules());
        self::assertSame(['sentence-length'], $checker->check('Lisez la.', Level::PlainLanguage, 'fr')->rules());
    }

    public function testTheVersionsLiveInMemoryForTests(): void
    {
        $container = $this->load([['store' => 'memory', 'panel_approvals' => 2]]);

        self::assertSame(InMemoryEasyReadStore::class, (string) $container->getAlias(EasyReadStoreInterface::class));
        self::assertTrue($container->getAlias(EasyReadStoreInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(DbalEasyReadStore::class));
        self::assertFalse($container->hasDefinition(EasyReadSchemaListener::class));
        self::assertSame(2, $container->getDefinition(EasyRead::class)->getArgument(4));
    }

    public function testTheServiceRunsTheWorkflowOnTheConfiguredConnectionAndPrefix(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (EasyReadTables::configure(Schema::editor()->create(), 'club_')->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $container = $this->load([['connection' => 'reading', 'table_prefix' => 'club_']]);
        $container->set('doctrine.dbal.reading_connection', $connection);
        $container->getDefinition('phil_easy_read.clock')->setFactory(null)->setClass(MockClock::class)->setArguments(['2026-06-01 12:00:00 UTC']);
        $container->compile(true);

        $easyRead = $container->get(EasyRead::class);
        self::assertInstanceOf(EasyRead::class, $easyRead);
        $version = $easyRead->draft('ana', new ContentRef('page', '7'), 'r1', Level::PlainLanguage, 'fr', new Audience('Parents', ['Phrases longues']), 'Lisez la lettre.');
        $easyRead->submit($version->id);
        $validated = $easyRead->review('bob', $version->id, ReviewerRole::Editor, true);

        self::assertSame(Status::Validated, $validated->status);
        self::assertEquals(new DateTimeImmutable('2026-06-01 12:00:00 UTC'), $validated->updatedAt);
        self::assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM club_version WHERE validated_slot IS NOT NULL'));
    }

    public function testTheLocalesTheLogoAndThePrefixReachTheirServices(): void
    {
        $container = $this->load([['table_prefix' => 'club_', 'locales' => ['fr-CA', 'en'], 'twig' => ['logo' => '/logo.svg'], 'connection' => 'reading']]);

        self::assertSame(['fr-CA', 'en'], $container->getDefinition(DraftType::class)->getArgument(0));
        self::assertSame('/logo.svg', $container->getDefinition(EasyReadExtension::class)->getArgument(1));
        self::assertSame('club_', $container->getDefinition(EasyReadPrivacy::class)->getArgument(1));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'reading']], $container->getDefinition(EasyReadSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testThePrivacyAnswersCanBeTurnedOff(): void
    {
        self::assertFalse($this->load([['privacy' => ['enabled' => false]]])->hasDefinition(EasyReadPrivacy::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongConfigurations(): iterable
    {
        yield 'a store' => [['store' => 'file'], 'phil_easy_read.store'];
        yield 'a prefix with a capital' => [['table_prefix' => 'Club_'], 'A table prefix is a lowercase letter'];
        yield 'a prefix that is not a string' => [['table_prefix' => 7], 'A table prefix is a lowercase letter'];
        yield 'no approval of readers' => [['panel_approvals' => 0], 'phil_easy_read.panel_approvals'];
        yield 'too many approvals of readers' => [['panel_approvals' => 21], 'phil_easy_read.panel_approvals'];
        yield 'no locale' => [['locales' => []], 'phil_easy_read.locales'];
        yield 'a locale that is not BCP 47' => [['locales' => ['french']], 'A locale is a BCP 47 tag'];
        yield 'a locale that is not a string' => [['locales' => [7]], 'A locale is a BCP 47 tag'];
        yield 'a limit of zero' => [['rules' => ['sentence_length' => ['easy_read' => 0]]], 'phil_easy_read.rules.sentence_length.easy_read'];
        yield 'a plain-language limit of zero' => [['rules' => ['long_words' => ['plain_language' => 0]]], 'phil_easy_read.rules.long_words.plain_language'];
        yield 'an empty custom rule' => [['rules' => ['custom' => ['']]], 'phil_easy_read.rules.custom'];
        yield 'an empty connection' => [['connection' => ''], 'phil_easy_read.connection'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrongConfigurations')]
    public function testAWrongConfigurationIsRefused(array $config, string $message): void
    {
        try {
            $this->load([$config]);
            self::fail('The configuration was accepted.');
        } catch (InvalidConfigurationException $invalidConfigurationException) {
            self::assertStringContainsString($message, $invalidConfigurationException->getMessage());
        }
    }

    public function testTheLongestPrefixAndRegionalLocalesAreAccepted(): void
    {
        $container = $this->load([['table_prefix' => 'c'.str_repeat('a', 39), 'locales' => ['fr-CA', 'zh-Hant-TW'], 'panel_approvals' => 20]]);

        self::assertSame(20, $container->getDefinition(EasyRead::class)->getArgument(4));
        self::assertSame(['fr-CA', 'zh-Hant-TW'], $container->getDefinition(DraftType::class)->getArgument(0));
    }

    /**
     * @param array<string, mixed>                    $rules
     * @param (callable(ContainerBuilder): void)|null $register
     */
    private function checker(array $rules, ?callable $register = null): Checker
    {
        $container = $this->load([['store' => 'memory', 'rules' => $rules]]);

        if (null !== $register) {
            $register($container);
        }

        $container->compile(true);
        $checker = $container->get(Checker::class);
        self::assertInstanceOf(Checker::class, $checker);

        return $checker;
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
        $extension = new PhilEasyReadBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
