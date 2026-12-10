<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\EasyRead\Checker;
use Phil\EasyRead\Contract\EasyReadStoreInterface;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\InMemoryEasyReadStore;
use Phil\EasyRead\Rule\Capitals;
use Phil\EasyRead\Rule\Limits;
use Phil\EasyRead\Rule\LongWords;
use Phil\EasyRead\Rule\NumbersAsWords;
use Phil\EasyRead\Rule\ParagraphLength;
use Phil\EasyRead\Rule\PassiveVoice;
use Phil\EasyRead\Rule\SentenceLength;
use Phil\EasyRead\Rule\SpecialCharacters;
use Phil\EasyReadBundle\Infrastructure\Doctrine\DbalEasyReadStore;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadSchemaListener;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadTables;
use Phil\EasyReadBundle\Infrastructure\Form\DraftType;
use Phil\EasyReadBundle\Infrastructure\Form\JustificationsType;
use Phil\EasyReadBundle\Infrastructure\Form\ReviewType;
use Phil\EasyReadBundle\Infrastructure\Form\ReviseType;
use Phil\EasyReadBundle\Infrastructure\Privacy\EasyReadPrivacy;
use Phil\EasyReadBundle\Infrastructure\Twig\EasyReadExtension;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Form\AbstractType;
use Twig\Attribute\AsTwigFunction;

/**
 * The simpler versions of phil/easy-read in a Symfony application: the service with its rules and the approvals of
 * readers from configuration, the versions in Doctrine with one validated version per content item, level and locale,
 * the forms to draft, revise, justify and review, the validated version beside its source in Twig, and the export and
 * the erasure of phil/privacy-bundle.
 *
 * ```yaml
 * phil_easy_read:
 *     panel_approvals: 3             # readers who approve an easy-read version
 *     locales: [fr, en]              # offered by the draft form
 *     rules:
 *         sentence_length: { plain_language: 20, easy_read: 12 }
 *         passive_voice: true        # left out by default
 *         custom: [App\EasyRead\HouseStyle]
 *     twig:
 *         logo: /images/easy-to-read.svg
 * ```
 */
final class PhilEasyReadBundle extends AbstractBundle
{
    private const string LOCALE = '/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3}$/D';

    /** The measuring rules, by configuration key: their class and their default limits. */
    private const array MEASURES = [
        'sentence_length' => [SentenceLength::class, 25, 15],
        'paragraph_length' => [ParagraphLength::class, 6, 5],
        'long_words' => [LongWords::class, 15, 12],
    ];

    /**
     * The other rules of the library, by configuration key: their class and whether they run by default. The passive
     * voice stays off while it finds the French verbs of motion that take "être".
     */
    private const array SWITCHES = [
        'passive_voice' => [PassiveVoice::class, false],
        'capitals' => [Capitals::class, true],
        'numbers_as_words' => [NumbersAsWords::class, true],
        'special_characters' => [SpecialCharacters::class, true],
    ];

    #[Override]
    protected string $extensionAlias = 'phil_easy_read';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();

        $children->booleanNode('enabled')
            ->info("Registers the bundle's services.")
            ->defaultTrue();
        $children->enumNode('store')
            ->info('Where the versions are kept: "doctrine", or "memory" for tests.')
            ->values(['doctrine', 'memory'])
            ->defaultValue('doctrine');
        $children->scalarNode('connection')
            ->info('The Doctrine DBAL connection of the tables.')
            ->cannotBeEmpty()
            ->defaultValue('default');
        $children->scalarNode('table_prefix')
            ->info('The prefix of the two tables, <prefix>version and <prefix>review.')
            ->defaultValue(EasyReadTables::DEFAULT_PREFIX)
            ->validate()->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match(EasyReadTables::PREFIX_PATTERN, $prefix))->thenInvalid('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; %s is not.');
        $children->integerNode('panel_approvals')
            ->info("The approvals of readers an easy-read version needs, beside an editor's.")
            ->min(1)
            ->max(EasyRead::MAX_PANEL_APPROVALS)
            ->defaultValue(1);
        $children->arrayNode('locales')
            ->info('The locales the draft form offers, BCP 47 tags such as "fr" or "fr-CA".')
            ->requiresAtLeastOneElement()
            ->defaultValue(['fr', 'en'])
            ->scalarPrototype()
                ->validate()->ifTrue(static fn (mixed $locale): bool => !\is_string($locale) || 1 !== preg_match(self::LOCALE, $locale))->thenInvalid('A locale is a BCP 47 tag, such as "fr", "fr-CA" or "en"; %s is not.');

        $rules = $children->arrayNode('rules')
            ->info('The rules the checker runs, in this order, then the custom ones.')
            ->addDefaultsIfNotSet()
            ->children();

        foreach (self::MEASURES as $key => [, $plainLanguage, $easyRead]) {
            $this->measure($rules, $key, $plainLanguage, $easyRead);
        }

        foreach (self::SWITCHES as $key => [, $default]) {
            $rules->booleanNode($key)->defaultValue($default);
        }

        $rules->arrayNode('custom')
            ->info('The services, each a RuleInterface, of the rules of the house style.')
            ->scalarPrototype()->cannotBeEmpty();

        $children->arrayNode('twig')
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('logo')
                    ->info('The address of the easy-to-read logo, shown on the versions that may carry it once the application holds the right to use it; none when null.')
                    ->defaultNull();

        $children->arrayNode('privacy')
            ->addDefaultsIfNotSet()
            ->children()
                ->booleanNode('enabled')
                    ->info('Answers the export and the erasure of phil/privacy-bundle, when installed.')
                    ->defaultTrue();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, connection: string, table_prefix: string, panel_approvals: int, locales: list<string>, rules: array<string, mixed>, twig: array{logo: ?string}, privacy: array{enabled: bool}} $config */
        $builder->setParameter('phil_easy_read.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();
        $services->set('phil_easy_read.clock', Clock::class)->factory(Clock::get(...));
        $services->set(Checker::class)->args([$this->rules($config['rules'])])->public();
        $this->store($config['store'], $config['connection'], $config['table_prefix'], $container);

        $services->set(EasyRead::class)
            ->args([
                new Reference(EasyReadStoreInterface::class),
                new Reference('phil_easy_read.clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Reference(Checker::class),
                $config['panel_approvals'],
            ])
            ->public();

        if (class_exists(AsTwigFunction::class)) {
            $services->set(EasyReadExtension::class)
                ->args([new Reference(EasyRead::class), $config['twig']['logo']])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime');
        }

        if (class_exists(AbstractType::class)) {
            $translator = new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE);
            $services->set(DraftType::class)->args([$config['locales'], $translator])->tag('form.type');

            foreach ([ReviseType::class, JustificationsType::class, ReviewType::class] as $type) {
                $services->set($type)->args([$translator])->tag('form.type');
            }
        }

        if ($config['privacy']['enabled'] && interface_exists(PersonalDataEraser::class)) {
            $services->set(EasyReadPrivacy::class)
                ->args([new Reference(EasyRead::class), $config['table_prefix']])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }

    private function measure(NodeBuilder $rules, string $key, int $plainLanguage, int $easyRead): void
    {
        $limits = $rules->arrayNode($key)
            ->addDefaultsIfNotSet()
            ->canBeDisabled()
            ->children();
        $limits->integerNode('plain_language')->min(1)->defaultValue($plainLanguage);
        $limits->integerNode('easy_read')->min(1)->defaultValue($easyRead);
    }

    /**
     * The rules of the checker, as definitions of the library's rules then references to the custom ones.
     *
     * @param array<string, mixed> $config
     *
     * @return list<Definition|Reference>
     */
    private function rules(array $config): array
    {
        $rules = [];

        foreach (self::MEASURES as $key => [$class]) {
            /** @var array{enabled: bool, plain_language: int, easy_read: int} $measure */
            $measure = $config[$key];

            if ($measure['enabled']) {
                $rules[] = new Definition($class, [new Definition(Limits::class, [$measure['plain_language'], $measure['easy_read']])]);
            }
        }

        foreach (self::SWITCHES as $key => [$class]) {
            if (true === $config[$key]) {
                $rules[] = new Definition($class);
            }
        }

        /** @var list<string> $custom */
        $custom = $config['custom'];

        foreach ($custom as $service) {
            $rules[] = new Reference($service);
        }

        return $rules;
    }

    private function store(string $store, string $connection, string $prefix, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if ('memory' === $store) {
            $services->set(InMemoryEasyReadStore::class);
            $services->alias(EasyReadStoreInterface::class, InMemoryEasyReadStore::class)->public();

            return;
        }

        $reference = new Reference(\sprintf('doctrine.dbal.%s_connection', $connection));
        $services->set(DbalEasyReadStore::class)->args([$reference, $prefix]);
        $services->alias(EasyReadStoreInterface::class, DbalEasyReadStore::class)->public();

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $services->set(EasyReadSchemaListener::class)
                ->args([$reference, $prefix])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }
}
