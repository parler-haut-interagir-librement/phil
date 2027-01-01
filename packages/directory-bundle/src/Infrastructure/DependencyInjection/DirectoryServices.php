<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\DependencyInjection;

use Closure;
use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\Repository\DimensionContentRepository;
use Phil\ContentBundle\Infrastructure\Search\ContentDocumentProvider;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Phil\DirectoryBundle\Application\Capability\AddressPipeline;
use Phil\DirectoryBundle\Application\Capability\ContactPipeline;
use Phil\DirectoryBundle\Application\Capability\EditedByPipeline;
use Phil\DirectoryBundle\Application\Capability\GenreDataPipeline;
use Phil\DirectoryBundle\Application\Capability\LocationPipeline;
use Phil\DirectoryBundle\Application\Capability\RelatedPipeline;
use Phil\DirectoryBundle\Application\Claim\Claims;
use Phil\DirectoryBundle\Application\Contract\GenreCategories;
use Phil\DirectoryBundle\Application\Contract\GenreFields;
use Phil\DirectoryBundle\Application\Contract\GenreHours;
use Phil\DirectoryBundle\Application\Contract\GenrePrices;
use Phil\DirectoryBundle\Application\Contract\ImportedListings;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Genre;
use Phil\DirectoryBundle\Application\GenreData;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Application\Import\ListingImporter;
use Phil\DirectoryBundle\Application\RelatedLookup;
use Phil\DirectoryBundle\Application\Relation;
use Phil\DirectoryBundle\Application\Relations;
use Phil\DirectoryBundle\Application\UserErasure;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Repository\ClaimRepository;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\DirectoryBundle\Infrastructure\Console\PurgeClaimsCommand;
use Phil\DirectoryBundle\Infrastructure\CustomFields\CustomGenreFields;
use Phil\DirectoryBundle\Infrastructure\Doctrine\AddressCapabilityMapping;
use Phil\DirectoryBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\DirectoryBundle\Infrastructure\Doctrine\ContactCapabilityMapping;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineClaimRepository;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineImportedListings;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineRelatedLookup;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineUserErasure;
use Phil\DirectoryBundle\Infrastructure\Doctrine\EditedByCapabilityMapping;
use Phil\DirectoryBundle\Infrastructure\Doctrine\GenreDataCapabilityMapping;
use Phil\DirectoryBundle\Infrastructure\Doctrine\LocationCapabilityMapping;
use Phil\DirectoryBundle\Infrastructure\Doctrine\RelatedCapabilityMapping;
use Phil\DirectoryBundle\Infrastructure\Form\ClaimDecisionType;
use Phil\DirectoryBundle\Infrastructure\Form\EditorsType;
use Phil\DirectoryBundle\Infrastructure\Form\ListingContactType;
use Phil\DirectoryBundle\Infrastructure\Form\ListingType;
use Phil\DirectoryBundle\Infrastructure\Form\PriceLineType;
use Phil\DirectoryBundle\Infrastructure\Form\WordsType;
use Phil\DirectoryBundle\Infrastructure\Http\ClaimController;
use Phil\DirectoryBundle\Infrastructure\Http\DirectoryController;
use Phil\DirectoryBundle\Infrastructure\Http\NearbyController;
use Phil\DirectoryBundle\Infrastructure\Moderation\ListingModerationTarget;
use Phil\DirectoryBundle\Infrastructure\Money\LibraryGenrePrices;
use Phil\DirectoryBundle\Infrastructure\OpeningHours\LibraryGenreHours;
use Phil\DirectoryBundle\Infrastructure\Privacy\DirectoryPrivacy;
use Phil\DirectoryBundle\Infrastructure\Routing\DirectoryRoutes;
use Phil\DirectoryBundle\Infrastructure\Search\VisibleListings;
use Phil\DirectoryBundle\Infrastructure\Security\Actors;
use Phil\DirectoryBundle\Infrastructure\Security\ListingVoter;
use Phil\DirectoryBundle\Infrastructure\Sitemap\DirectoryUrlProvider;
use Phil\DirectoryBundle\Infrastructure\Taxonomy\AssignPublishedCategories;
use Phil\DirectoryBundle\Infrastructure\Taxonomy\TaxonomyGenreCategories;
use Phil\Geo\Geocoding\Geocoder;
use Phil\ModerationBundle\Application\Submissions;
use Phil\MoneyBundle\Application\AcceptedCurrencies;
use Phil\MoneyBundle\Infrastructure\Form\MoneyType;
use Phil\OpeningHoursBundle\Infrastructure\Form\OpeningHoursType;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\TaxonomyBundle\Application\Taxonomy;
use Phil\TaxonomyBundle\Domain\Repository\TaxonomyRepository;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the directory: the genres and their relations, `Directory`, the six capabilities in the pipeline and the mapping of
 * content-bundle, the listener that gives the genre and the author the binary collation, the actor and the voter of
 * Symfony Security, the forms, the controller, the routes of the genres, the pages of the sitemap, and,
 * when they are installed, the directory's module of `phil/privacy-bundle` and what `phil/search-bundle` leaves out.
 *
 * @phpstan-type DirectoryConfig array{genres: array<string, array{path: string, title: string, fields: string|null, categories: string|null, opening_hours: bool, list_closed: bool, contact_details: bool, claims: bool, reports: bool, nearby: bool, listed: bool, contacts: bool, prices: bool}>, relations: array<string, array{from: string, to: string, multiple: bool, title: string, inverse_title: string}>, admin_role: string, publish_every_change: bool, page_size: int, waiting_claims: int, claim_proof_months: int, sitemap_locale: string, allow_localhost: bool, words: array{new: string, edit: string, editors: string, history: string, publish: string, refuse: string, confirm: string, claim: string, claims: string, nearby: string}}
 */
final class DirectoryServices
{
    /** The tags content-bundle collects its pipeline and its capability mappings by. */
    public const array CONTENT_TAGS = ['phil_content.data_mapper', 'phil_content.merger', 'phil_content.normalizer'];

    public const string CAPABILITY_MAPPING_TAG = 'phil_content.capability_mapping';

    /**
     * @param DirectoryConfig $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        // The identifiers, which the application does not scan: their Doctrine types come from the tag.
        $container->register(ListingId::class, ListingId::class)->addResourceTag(IdentifierTypesPass::TAG);
        $container->register(ClaimId::class, ClaimId::class)->addResourceTag(IdentifierTypesPass::TAG);

        $genres = [];

        foreach ($config['genres'] as $key => $genre) {
            $genres[] = new Definition(Genre::class, [$key, $genre['path'], $genre['title'], $genre['fields'], $genre['categories'], $genre['opening_hours'], $genre['list_closed'], $genre['contact_details'], $genre['claims'], $genre['reports'], $genre['nearby'], $genre['listed'], $genre['contacts'], $genre['prices']]);
        }

        $container->register(Genres::class, Genres::class)->setArguments([$genres]);
        $relations = [];

        foreach ($config['relations'] as $key => $relation) {
            $relations[] = new Definition(Relation::class, [$key, $relation['from'], $relation['to'], $relation['title'], $relation['inverse_title'], $relation['multiple']]);
        }

        $container->register(Relations::class, Relations::class)->setArguments([$relations]);
        // After the mapping listener of content-bundle, which maps `editedBy` on the same event.
        $container->register(BinaryKeysListener::class, BinaryKeysListener::class)->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata', 'priority' => -10]);
        $container->register(DoctrineUserErasure::class, DoctrineUserErasure::class)
            ->setArguments([new Reference('doctrine.orm.entity_manager')]);
        $container->setAlias(UserErasure::class, DoctrineUserErasure::class);
        $container->register(DoctrineRelatedLookup::class, DoctrineRelatedLookup::class)
            ->setArguments([new Reference('doctrine.orm.entity_manager')]);
        $container->setAlias(RelatedLookup::class, DoctrineRelatedLookup::class);
        self::registerGenreData($container, $config['genres'], class_exists(...));
        $container->register(DoctrineImportedListings::class, DoctrineImportedListings::class)
            ->setArguments([new Reference('doctrine.orm.entity_manager')]);
        $container->setAlias(ImportedListings::class, DoctrineImportedListings::class);
        $container->register(ListingImporter::class, ListingImporter::class)
            ->setArguments([new Reference(Directory::class), new Reference(ImportedListings::class)])
            ->setPublic(true);
        $container->register(Directory::class, Directory::class)
            ->setAutowired(true)
            ->setArgument('$publishEveryChange', $config['publish_every_change'])
            ->setArgument('$relations', new Reference(Relations::class))
            ->setArgument('$genreData', new Reference(GenreData::class))
            ->setPublic(true);

        foreach ([ContactPipeline::class, AddressPipeline::class, LocationPipeline::class, RelatedPipeline::class, GenreDataPipeline::class, EditedByPipeline::class] as $pipeline) {
            $definition = $container->register($pipeline, $pipeline);

            foreach (self::CONTENT_TAGS as $tag) {
                $definition->addTag($tag);
            }
        }

        foreach ([ContactCapabilityMapping::class, AddressCapabilityMapping::class, LocationCapabilityMapping::class, RelatedCapabilityMapping::class, GenreDataCapabilityMapping::class, EditedByCapabilityMapping::class] as $mapping) {
            $container->register($mapping, $mapping)->addTag(self::CAPABILITY_MAPPING_TAG);
        }

        $container->register(Actors::class, Actors::class)
            ->setArguments([new Reference('security.token_storage'), new Reference('security.authorization_checker'), $config['admin_role']]);
        $container->register(ListingVoter::class, ListingVoter::class)
            ->setArguments([new Reference(Directory::class), $config['admin_role'], new Reference('security.role_hierarchy', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->addTag('security.voter');

        foreach ([ListingType::class, ListingContactType::class, EditorsType::class, WordsType::class, ClaimDecisionType::class] as $type) {
            $container->register($type, $type)
                ->setArguments([new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
                ->addTag('form.type');
        }

        $container->register(DirectoryController::class, DirectoryController::class)
            ->setArguments([new Reference(Directory::class), new Reference(Genres::class), new Reference(Actors::class), new Reference('form.factory'), new Reference('twig'), new Reference('router'), new Reference(GenreData::class), $config['page_size'], new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->setPublic(true)
            ->addTag('controller.service_arguments');
        self::registerClaims($container, $config['waiting_claims'], $config['claim_proof_months']);
        $container->register(NearbyController::class, NearbyController::class)
            ->setArguments([new Reference(Directory::class), new Reference(Genres::class), new Reference('form.factory'), new Reference('twig'), new Reference(Geocoder::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->setPublic(true)
            ->addTag('controller.service_arguments');
        self::registerReports($container, $config['genres'], $config['sitemap_locale'], class_exists(...));
        $container->register(DirectoryRoutes::class, DirectoryRoutes::class)
            ->setArguments([new Reference(Genres::class), $config['words']])
            ->addTag('routing.loader');
        $container->register(DirectoryUrlProvider::class, DirectoryUrlProvider::class)
            ->setArguments([new Reference(Directory::class), new Reference(Genres::class), new Reference('router'), $config['sitemap_locale'], $config['allow_localhost']])
            ->addTag('phil_sitemap.url_provider');

        $bundles = $container->getParameterBag()->all()['kernel.bundles'] ?? [];

        if (\is_array($bundles) && isset($bundles['PhilSearchBundle'])) {
            $container->register(VisibleListings::class, VisibleListings::class)
                ->setArguments([new Reference(ContentDocumentProvider::class), new Reference('doctrine.orm.entity_manager')])
                ->addTag('phil_search.provider');
        }

        if (interface_exists(PersonalDataEraser::class)) {
            $container->register(DirectoryPrivacy::class, DirectoryPrivacy::class)
                ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference(UserErasure::class), new Reference(ContentNormalizer::class)])
                ->addTag('phil_privacy.exporter')
                ->addTag('phil_privacy.eraser');
        }
    }

    private static function registerClaims(ContainerBuilder $container, int $waiting, int $proofMonths): void
    {
        $container->register(DoctrineClaimRepository::class, DoctrineClaimRepository::class)
            ->setArguments([new Reference('doctrine.orm.entity_manager')]);
        $container->setAlias(ClaimRepository::class, DoctrineClaimRepository::class);
        $container->register(Claims::class, Claims::class)
            ->setAutowired(true)
            ->setArgument('$maxWaiting', $waiting)
            ->setArgument('$proofMonths', $proofMonths)
            ->setPublic(true);
        $container->register(PurgeClaimsCommand::class, PurgeClaimsCommand::class)
            ->setArguments([new Reference(Claims::class)])
            ->addTag('console.command');
        $container->register(ClaimController::class, ClaimController::class)
            ->setArguments([new Reference(Claims::class), new Reference(Directory::class), new Reference(Genres::class), new Reference(Actors::class), new Reference('form.factory'), new Reference('twig'), new Reference('router'), new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->setPublic(true)
            ->addTag('controller.service_arguments');
    }

    /**
     * The listings as what `phil/moderation-bundle` moderates, when a genre lets its readers report them.
     *
     * @internal
     *
     * @param array<string, array{path: string, title: string, fields: string|null, categories: string|null, opening_hours: bool, list_closed: bool, contact_details: bool, claims: bool, reports: bool, nearby: bool, listed: bool, contacts: bool, prices: bool}> $genres
     * @param Closure(class-string): bool                                                                                                                                                                                                                           $installed whether a class of the bundle exists
     *
     * @throws InvalidConfigurationException when a genre asks for it and the bundle is not installed
     */
    public static function registerReports(ContainerBuilder $container, array $genres, string $locale, Closure $installed): void
    {
        if (!array_any($genres, static fn (array $genre): bool => $genre['reports'])) {
            return;
        }

        self::requires($installed(Submissions::class), 'reports', 'phil/moderation-bundle');
        $container->register(ListingModerationTarget::class, ListingModerationTarget::class)
            ->setArguments([new Reference(Directory::class), new Reference(Genres::class), new Reference('router'), $locale])
            ->addTag('phil_moderation.target');
    }

    /**
     * What the genres add to their listings, each from the bundle that brings it: none is registered unless a genre asks
     * for it.
     *
     * @internal
     *
     * @param array<string, array{path: string, title: string, fields: string|null, categories: string|null, opening_hours: bool, list_closed: bool, contact_details: bool, claims: bool, reports: bool, nearby: bool, listed: bool, contacts: bool, prices: bool}> $genres
     * @param Closure(class-string): bool                                                                                                                                                                                                                           $installed whether a class of these bundles exists
     *
     * @throws InvalidConfigurationException when a genre asks for a bundle that is not installed
     */
    public static function registerGenreData(ContainerBuilder $container, array $genres, Closure $installed): void
    {
        if (array_any($genres, static fn (array $genre): bool => null !== $genre['fields'])) {
            self::requires($installed(Schemas::class), 'fields', 'phil/custom-fields-bundle');
            // Lazy: the values ask the voters what a person sees, and the voter of the directory asks the directory.
            $container->register(CustomGenreFields::class, CustomGenreFields::class)
                ->setArguments([new Reference(Schemas::class), new Reference(FieldValues::class)])
                ->setLazy(true)
                ->addTag('proxy', ['interface' => GenreFields::class]);
            $container->setAlias(GenreFields::class, CustomGenreFields::class);
        }

        if (array_any($genres, static fn (array $genre): bool => null !== $genre['categories'])) {
            self::requires($installed(Taxonomy::class), 'categories', 'phil/taxonomy-bundle');
            $container->register(TaxonomyGenreCategories::class, TaxonomyGenreCategories::class)
                ->setArguments([new Reference(Taxonomy::class), new Reference(TaxonomyRepository::class)]);
            $container->setAlias(GenreCategories::class, TaxonomyGenreCategories::class);
            $container->register(AssignPublishedCategories::class, AssignPublishedCategories::class)
                ->setArguments([new Reference(Genres::class), new Reference(GenreCategories::class), new Reference(ContentRootRepository::class), new Reference(DimensionContentRepository::class)])
                ->addTag('kernel.event_listener', ['event' => AssignPublishedCategories::EVENT]);
        }

        if (array_any($genres, static fn (array $genre): bool => $genre['opening_hours'])) {
            self::requires($installed(OpeningHoursType::class), 'opening_hours', 'phil/opening-hours-bundle');
            $container->register(LibraryGenreHours::class, LibraryGenreHours::class);
            $container->setAlias(GenreHours::class, LibraryGenreHours::class);
        }

        if (array_any($genres, static fn (array $genre): bool => $genre['prices'])) {
            self::requires($installed(MoneyType::class), 'prices', 'phil/money-bundle');
            $container->register(LibraryGenrePrices::class, LibraryGenrePrices::class);
            $container->setAlias(GenrePrices::class, LibraryGenrePrices::class);
            $container->register(PriceLineType::class, PriceLineType::class)
                ->setArguments([new Reference(AcceptedCurrencies::class), new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
                ->addTag('form.type');
        }

        $container->register(GenreData::class, GenreData::class)->setArguments(array_map(
            static fn (string $port): Reference => new Reference($port, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            [GenreFields::class, GenreCategories::class, GenreHours::class, GenrePrices::class],
        ));
    }

    /**
     * @throws InvalidConfigurationException
     */
    private static function requires(bool $installed, string $option, string $package): void
    {
        if (!$installed) {
            throw new InvalidConfigurationException(\sprintf('The option "%1$s" of a genre needs %2$s: run "composer require %2$s".', $option, $package));
        }
    }

    /**
     * The pass of `phil/ddd-bundle` that registers the type of a listing's identifier, whichever of the bundles that run
     * it the application registers: with them, it runs more than once and registers the same types.
     */
    public static function passes(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new IdentifierTypesPass());
    }

    /**
     * What the directory adds to DoctrineBundle — the mapping of its entities — and to content-bundle — the root of a
     * listing.
     *
     * @return array{doctrine: array<string, mixed>, phil_content: array<string, mixed>}
     */
    public static function prepended(string $bundlePath): array
    {
        return [
            'doctrine' => [
                'orm' => ['mappings' => ['PhilDirectory' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => $bundlePath.'/src/Domain/Model',
                    'prefix' => 'Phil\DirectoryBundle\Domain\Model',
                ]]],
            ],
            'phil_content' => ['roots' => [Listing::class]],
        ];
    }
}
