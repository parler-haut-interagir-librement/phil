<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle;

use Override;
use Phil\ClassifiedsBundle\Domain\Category\CategoriesFactory;
use Phil\Listings\Moderation;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * Classified ads between members, without payment, as one kind of `phil/listings` listing: categories with their own
 * fields, a price, photos kept by `phil/media-bundle`, a handover at an event
 * or in a public place, and answers the author accepts.
 *
 * ```yaml
 * phil_classifieds:
 *     categories:
 *         games:
 *             label: 'Board games'
 *             fields:
 *                 condition: { type: choice, label: 'Condition', choices: { new: 'New', used: 'Used' }, required: true }
 * ```
 *
 * @phpstan-import-type Config from ClassifiedsServices
 */
final class PhilClassifiedsBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_classifieds';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();
        $children
            ->booleanNode('enabled')
                ->info("Registers the bundle's services.")
                ->defaultTrue()
            ->end()
            ->stringNode('kind')
                ->info('The kind of listing an ad is, distinct from the other kinds of the site.')
                ->cannotBeEmpty()
                ->defaultValue('classifieds')
            ->end();
        $this->life($children);
        $this->photos($children);
        $children
            ->arrayNode('currencies')
                ->info('The currencies of the prices, as ISO 4217 codes; the first is that of a search that names none.')
                ->stringPrototype()->end()
                ->defaultValue(['CAD'])
                ->requiresAtLeastOneElement()
            ->end()
            ->append($this->categories())
            ->append($this->meetingPlaces());
    }

    /**
     * The entities are mapped.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilClassifiedsBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\ClassifiedsBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_classifieds.enabled', $config['enabled']);

        if ($config['enabled']) {
            $bundles = $builder->hasParameter('kernel.bundles') ? (array) $builder->getParameter('kernel.bundles') : [];
            ClassifiedsServices::register($container->services(), $config, isset($bundles['PhilCalendarBundle']), isset($bundles['PhilPrivacyBundle']));
        }
    }

    private function life(NodeBuilder $children): void
    {
        $children
            ->integerNode('lifetime_days')
                ->info('How long an ad stays published: 1 to 365 days.')
                ->defaultValue(30)
            ->end()
            ->integerNode('reminder_days')
                ->info('How many days before its expiry the author is reminded to extend it, fewer than lifetime_days; 0 for no reminder.')
                ->defaultValue(3)
            ->end()
            ->integerNode('extension_days')
                ->info('How many days one extension adds: 1 to 365.')
                ->defaultValue(30)
            ->end()
            ->integerNode('max_extensions')
                ->info('How many times an ad may be extended or relaunched: 0 to 52.')
                ->defaultValue(3)
            ->end()
            ->integerNode('edit_hours')
                ->info('How many hours the author may edit an ad after its publication or its last relaunch: 1 to 8760; 0 for no limit.')
                ->defaultValue(24)
                ->min(0)
            ->end()
            ->enumNode('moderation')
                ->info('Whether a moderator reads an ad before or after it is published.')
                ->values(array_map(static fn (Moderation $moderation): string => $moderation->value, Moderation::cases()))
                ->defaultValue(Moderation::AfterPublication->value)
            ->end()
            ->integerNode('reports_to_hide')
                ->info("How many distinct members' reports hide a published ad until a moderator decides: 1 to 100.")
                ->defaultValue(3)
            ->end()
            ->integerNode('minimum_age')
                ->info('The youngest age that may answer any ad; a category or an ad may ask for an older one. None by default.')
                ->defaultNull()
            ->end()
            ->integerNode('max_open_responses')
                ->info('How many waiting and accepted responses one ad takes: 1 to 10 000.')
                ->defaultValue(50)
            ->end()
            ->integerNode('closed_days')
                ->info('How many days the page of an ad sold, given or swapped stays, marked so: 0 to 90.')
                ->defaultValue(7)
                ->min(0)
                ->max(90)
            ->end()
            ->integerNode('retention_days')
                ->info('How many days an ad that ended, or was never submitted, is kept before phil:classifieds:purge deletes it: 91 to 3650.')
                ->defaultValue(365)
                ->min(91)
                ->max(3650)
            ->end();
    }

    private function photos(NodeBuilder $children): void
    {
        $children
            ->arrayNode('photos')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max')
                        ->info('How many photos an ad takes: 0 to 24.')
                        ->defaultValue(8)
                        ->min(0)
                        ->max(24)
                    ->end()
                    ->integerNode('max_bytes')
                        ->info('The heaviest photo taken, in bytes: at most 52 428 800.')
                        ->defaultValue(10_485_760)
                        ->min(1)
                        ->max(52_428_800)
                    ->end()
                    ->stringNode('collection')
                        ->info('The collection of phil/media-bundle that keeps the photos, and nothing else.')
                        ->defaultValue('classifieds')
                        ->cannotBeEmpty()
                    ->end()
                    ->stringNode('format')
                        ->info('The format of phil/media-bundle the photos are shown in; "original" is the whole image. Either way without the metadata of the file received.')
                        ->defaultValue('original')
                        ->cannotBeEmpty()
                    ->end()
                ->end()
            ->end();
    }

    private function categories(): ArrayNodeDefinition
    {
        $categories = new ArrayNodeDefinition('categories');
        $categories
            ->info('The categories of the ads, by their key, in the order shown.')
            ->normalizeKeys(false)
            ->useAttributeAsKey('key')
            ->arrayPrototype()
                ->children()
                    ->stringNode('label')
                        ->info("A message of the application's own catalogue, or plain text; the key when it is not given.")
                        ->defaultNull()
                    ->end()
                    ->integerNode('minimum_age')
                        ->info('The youngest age that may answer an ad of the category.')
                        ->defaultNull()
                    ->end()
                    ->arrayNode('notice')
                        ->info('The warning of a category whose products are often recalled or banned: toys, helmets, articles for children.')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->arrayNode('links')
                                ->info('The "https" address of the official list of recalls, by language, or one address for all.')
                                ->beforeNormalization()->ifString()->then(static fn (string $link): array => ['default' => $link])->end()
                                ->normalizeKeys(false)
                                ->useAttributeAsKey('language')
                                ->stringPrototype()->end()
                            ->end()
                            ->stringNode('text')
                                ->info("A message of the application's own catalogue, or plain text; the bundle's sentence when it is not given.")
                                ->defaultNull()
                            ->end()
                        ->end()
                    ->end()
                    ->append($this->fields())
                ->end()
            ->end();

        return $categories;
    }

    private function meetingPlaces(): ArrayNodeDefinition
    {
        $places = new ArrayNodeDefinition('meeting_places');
        $places
            ->info('The public places proposed to hand things over, by their key, in the order shown: at most 100.')
            ->normalizeKeys(false)
            ->useAttributeAsKey('key')
            ->arrayPrototype()
                ->children()
                    ->stringNode('label')
                        ->info("A message of the application's own catalogue, or plain text; the key when it is not given.")
                        ->defaultNull()
                    ->end()
                    ->stringNode('address')
                        ->info('Its address, which everyone reads.')
                        ->isRequired()
                        ->cannotBeEmpty()
                    ->end()
                    ->booleanNode('neutral_zone')
                        ->info('Whether a city or its police mark it out for exchanges between people who do not know each other.')
                        ->defaultFalse()
                    ->end()
                    ->stringNode('note')
                        ->info("Its hours or its rules: a message of the application's own catalogue, or plain text.")
                        ->defaultNull()
                    ->end()
                    ->stringNode('link')
                        ->info('The "https" address of the page that presents it.')
                        ->defaultNull()
                    ->end()
                ->end()
            ->end();

        return $places;
    }

    private function fields(): ArrayNodeDefinition
    {
        $fields = new ArrayNodeDefinition('fields');
        $fields
            ->info('The fields of the category, by their key, in the order shown: at most 20.')
            ->normalizeKeys(false)
            ->useAttributeAsKey('key')
            ->arrayPrototype()
                ->children()
                    ->enumNode('type')
                        ->info('"choice", one or more of the choices; "number", a whole number; "flag", yes or no.')
                        ->values([CategoriesFactory::CHOICE, CategoriesFactory::NUMBER, CategoriesFactory::FLAG])
                        ->isRequired()
                    ->end()
                    ->stringNode('label')
                        ->info("A message of the application's own catalogue, or plain text; the key when it is not given.")
                        ->defaultNull()
                    ->end()
                    ->booleanNode('required')->defaultFalse()->end()
                    ->booleanNode('multiple')
                        ->info('With "choice": whether an ad may take several of them.')
                        ->defaultFalse()
                    ->end()
                    ->arrayNode('choices')
                        ->info('With "choice": the label of each choice, by its key.')
                        ->normalizeKeys(false)
                        ->useAttributeAsKey('key')
                        ->stringPrototype()->end()
                    ->end()
                    ->integerNode('min')->defaultNull()->end()
                    ->integerNode('max')->defaultNull()->end()
                ->end()
            ->end();

        return $fields;
    }
}
