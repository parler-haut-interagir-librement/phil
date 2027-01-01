<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit;

use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\Repository\DimensionContentRepository;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\CapabilityMapping;
use Phil\ContentBundle\Infrastructure\Search\ContentDocumentProvider;
use Phil\ContentBundle\PhilContentBundle;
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
use Phil\DirectoryBundle\Domain\Capability\AddressCapable;
use Phil\DirectoryBundle\Domain\Capability\ContactCapable;
use Phil\DirectoryBundle\Domain\Capability\EditedByCapable;
use Phil\DirectoryBundle\Domain\Capability\LocationCapable;
use Phil\DirectoryBundle\Domain\Capability\RelatedCapable;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Repository\ClaimRepository;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\DirectoryBundle\Infrastructure\Console\PurgeClaimsCommand;
use Phil\DirectoryBundle\Infrastructure\CustomFields\CustomGenreFields;
use Phil\DirectoryBundle\Infrastructure\DependencyInjection\DirectoryServices;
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
use Phil\DirectoryBundle\PhilDirectoryBundle;
use Phil\Geo\Geocoding\Geocoder;
use Phil\ModerationBundle\Infrastructure\DependencyInjection\ModerationServices;
use Phil\MoneyBundle\Application\AcceptedCurrencies;
use Phil\TaxonomyBundle\Application\Taxonomy;
use Phil\TaxonomyBundle\Domain\Repository\TaxonomyRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use stdClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Loader\LoaderResolver;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(PhilDirectoryBundle::class)]
#[CoversClass(DirectoryServices::class)]
#[CoversClass(DirectoryRoutes::class)]
#[CoversClass(ListingVoter::class)]
#[CoversClass(Actors::class)]
#[CoversClass(ContactCapabilityMapping::class)]
#[CoversClass(AddressCapabilityMapping::class)]
#[CoversClass(LocationCapabilityMapping::class)]
#[CoversClass(GenreDataCapabilityMapping::class)]
#[CoversClass(EditedByCapabilityMapping::class)]
final class InfrastructureTest extends TestCase
{
    public function testTheConfigurationAndTheServices(): void
    {
        $container = $this->load(['genres' => ['podcast' => ['path' => 'balados', 'title' => 'Balados']]]);

        self::assertSame('phil_directory', $this->extension()->getAlias());
        $genres = $container->getDefinition(Genres::class)->getArgument(0);
        self::assertIsArray($genres);
        self::assertInstanceOf(Definition::class, $genres[0]);
        self::assertSame([Genre::class, ['podcast', 'balados', 'Balados', null, null, false, true, false, false, false, false, false, false, false]], [$genres[0]->getClass(), $genres[0]->getArguments()]);
        self::assertTrue($container->getDefinition(Directory::class)->isAutowired());
        self::assertTrue($container->getDefinition(Directory::class)->isPublic());
        self::assertFalse($container->getDefinition(Directory::class)->getArgument('$publishEveryChange'));
        self::assertEquals(new Reference(Relations::class), $container->getDefinition(Directory::class)->getArgument('$relations'));
        self::assertSame([], $container->getDefinition(Relations::class)->getArgument(0));
        self::assertTrue($container->getDefinition(RelatedPipeline::class)->hasTag('phil_content.merger'));
        self::assertTrue($container->getDefinition(RelatedCapabilityMapping::class)->hasTag('phil_content.capability_mapping'));
        // The identifier of a listing is a resource for the Doctrine type of its class, never a service.
        self::assertTrue($container->getDefinition(ListingId::class)->hasTag(IdentifierTypesPass::TAG));
        self::assertTrue($container->getDefinition(ListingId::class)->hasTag('container.excluded'));

        $related = $this->load([
            'genres' => ['larp' => ['path' => 'gn', 'title' => 'GN'], 'larp_site' => ['path' => 'terrains', 'title' => 'Terrains']],
            'relations' => ['played_at' => ['from' => 'larp', 'to' => 'larp_site', 'title' => 'Joué à', 'inverse_title' => 'GN joués ici'], 'one' => ['from' => 'larp', 'to' => 'larp', 'multiple' => false, 'title' => 'a', 'inverse_title' => 'b']],
        ]);
        $relations = $related->getDefinition(Relations::class)->getArgument(0);
        self::assertIsArray($relations);
        self::assertInstanceOf(Definition::class, $relations[0]);
        self::assertInstanceOf(Definition::class, $relations[1]);
        self::assertSame([Relation::class, ['played_at', 'larp', 'larp_site', 'Joué à', 'GN joués ici', true]], [$relations[0]->getClass(), $relations[0]->getArguments()]);
        self::assertFalse($relations[1]->getArgument(5));

        foreach ([ContactPipeline::class, AddressPipeline::class, LocationPipeline::class, GenreDataPipeline::class, EditedByPipeline::class] as $pipeline) {
            self::assertSame(['phil_content.data_mapper', 'phil_content.merger', 'phil_content.normalizer'], array_keys($container->getDefinition($pipeline)->getTags()));
        }

        foreach ([ContactCapabilityMapping::class, AddressCapabilityMapping::class, LocationCapabilityMapping::class, GenreDataCapabilityMapping::class, EditedByCapabilityMapping::class] as $mapping) {
            self::assertTrue($container->getDefinition($mapping)->hasTag('phil_content.capability_mapping'));
        }

        self::assertSame([PhilContentBundle::DATA_MAPPER_TAG, PhilContentBundle::MERGER_TAG, PhilContentBundle::NORMALIZER_TAG], DirectoryServices::CONTENT_TAGS);
        self::assertSame(PhilContentBundle::CAPABILITY_MAPPING_TAG, DirectoryServices::CAPABILITY_MAPPING_TAG);
        self::assertEquals([new Reference('security.token_storage'), new Reference('security.authorization_checker'), 'ROLE_ADMIN'], $container->getDefinition(Actors::class)->getArguments());
        self::assertEquals([new Reference(Directory::class), 'ROLE_ADMIN', new Reference('security.role_hierarchy', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(ListingVoter::class)->getArguments());
        self::assertTrue($container->getDefinition(ListingVoter::class)->hasTag('security.voter'));
        self::assertTrue($container->getDefinition(ListingType::class)->hasTag('form.type'));
        self::assertTrue($container->getDefinition(EditorsType::class)->hasTag('form.type'));
        self::assertEquals([new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(EditorsType::class)->getArguments());
        self::assertEquals([new Reference(Directory::class), new Reference(Genres::class), new Reference(Actors::class), new Reference('form.factory'), new Reference('twig'), new Reference('router'), new Reference(GenreData::class), 50, new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(DirectoryController::class)->getArguments());
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata', 'priority' => -10]]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertEquals([new Reference('doctrine.orm.entity_manager')], $container->getDefinition(DoctrineUserErasure::class)->getArguments());
        self::assertSame(DoctrineUserErasure::class, (string) $container->getAlias(UserErasure::class));
        self::assertEquals([new Reference('doctrine.orm.entity_manager')], $container->getDefinition(DoctrineRelatedLookup::class)->getArguments());
        self::assertSame(DoctrineRelatedLookup::class, (string) $container->getAlias(RelatedLookup::class));
        self::assertTrue($container->getDefinition(DirectoryController::class)->isPublic());
        self::assertTrue($container->getDefinition(DirectoryController::class)->hasTag('controller.service_arguments'));
        self::assertEquals([new Reference(Genres::class), ['new' => 'new', 'edit' => 'edit', 'editors' => 'editors', 'history' => 'history', 'publish' => 'publish', 'refuse' => 'refuse', 'confirm' => 'confirm', 'claim' => 'claim', 'claims' => 'claims', 'nearby' => 'nearby']], $container->getDefinition(DirectoryRoutes::class)->getArguments());
        self::assertTrue($container->getDefinition(DirectoryRoutes::class)->hasTag('routing.loader'));
        self::assertEquals([new Reference('doctrine.orm.entity_manager')], $container->getDefinition(DoctrineClaimRepository::class)->getArguments());
        self::assertSame(DoctrineClaimRepository::class, (string) $container->getAlias(ClaimRepository::class));
        self::assertSame([3, 6], [$container->getDefinition(Claims::class)->getArgument('$maxWaiting'), $container->getDefinition(Claims::class)->getArgument('$proofMonths')]);
        self::assertEquals([new Reference(Claims::class)], $container->getDefinition(PurgeClaimsCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(PurgeClaimsCommand::class)->hasTag('console.command'));

        foreach ([1, 120] as $months) {
            self::assertSame($months, $this->load(['claim_proof_months' => $months])->getDefinition(Claims::class)->getArgument('$proofMonths'));
        }

        self::assertTrue($container->getDefinition(Claims::class)->isPublic());
        self::assertTrue($container->getDefinition(Claims::class)->isAutowired());
        self::assertSame([[]], $container->getDefinition(ClaimId::class)->getTag(IdentifierTypesPass::TAG));
        self::assertEquals([new Reference(Claims::class), new Reference(Directory::class), new Reference(Genres::class), new Reference(Actors::class), new Reference('form.factory'), new Reference('twig'), new Reference('router'), new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(ClaimController::class)->getArguments());
        self::assertEquals([new Reference(Directory::class), new Reference(Genres::class), new Reference('form.factory'), new Reference('twig'), new Reference(Geocoder::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(NearbyController::class)->getArguments());
        self::assertTrue($this->load(['waiting_claims' => 1, 'genres' => ['shop' => ['path' => 'shops', 'title' => 'Shops', 'reports' => true]]])->hasDefinition(ListingModerationTarget::class));
        self::assertFalse($container->hasDefinition(ListingModerationTarget::class), 'No genre lets its readers report.');

        foreach ([ClaimController::class, NearbyController::class] as $controller) {
            self::assertTrue($container->getDefinition($controller)->isPublic());
            self::assertTrue($container->getDefinition($controller)->hasTag('controller.service_arguments'));
        }

        foreach ([WordsType::class, ClaimDecisionType::class] as $type) {
            self::assertEquals([new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition($type)->getArguments());
            self::assertTrue($container->getDefinition($type)->hasTag('form.type'));
        }
        self::assertEquals([new Reference(Directory::class), new Reference(Genres::class), new Reference('router'), '%kernel.default_locale%', false], $container->getDefinition(DirectoryUrlProvider::class)->getArguments());
        self::assertTrue($container->getDefinition(DirectoryUrlProvider::class)->hasTag('phil_sitemap.url_provider'));
        self::assertEquals([new Reference('doctrine.orm.entity_manager'), new Reference(UserErasure::class), new Reference(ContentNormalizer::class)], $container->getDefinition(DirectoryPrivacy::class)->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $container->getDefinition(DirectoryPrivacy::class)->getTags());

        $other = $this->load(['admin_role' => 'ROLE_EDITOR', 'publish_every_change' => true, 'page_size' => 20, 'sitemap_locale' => 'en', 'allow_localhost' => true, 'words' => ['new' => 'ajouter']]);
        self::assertSame(20, $other->getDefinition(DirectoryController::class)->getArgument(7));
        self::assertTrue($other->getDefinition(Directory::class)->getArgument('$publishEveryChange'));
        self::assertSame('ROLE_EDITOR', $other->getDefinition(Actors::class)->getArgument(2));
        self::assertSame('ROLE_EDITOR', $other->getDefinition(ListingVoter::class)->getArgument(1));
        self::assertSame(['en', true], [$other->getDefinition(DirectoryUrlProvider::class)->getArgument(3), $other->getDefinition(DirectoryUrlProvider::class)->getArgument(4)]);
        $words = $other->getDefinition(DirectoryRoutes::class)->getArgument(1);
        self::assertIsArray($words);
        self::assertSame('ajouter', $words['new']);
        self::assertSame([], $other->getDefinition(Genres::class)->getArgument(0));

        foreach ([1, 500] as $pageSize) {
            self::assertSame($pageSize, $this->load(['page_size' => $pageSize])->getDefinition(DirectoryController::class)->getArgument(7), 'the bounds are allowed');
        }
    }

    public function testTheSearchLeavesListingsOutOnlyWhenItIsInstalled(): void
    {
        self::assertFalse($this->load([])->has(VisibleListings::class));
        self::assertFalse($this->load([], ['TwigBundle' => 'TwigBundle'])->has(VisibleListings::class));

        $visible = $this->load([], ['PhilSearchBundle' => 'PhilSearchBundle'])->getDefinition(VisibleListings::class);
        self::assertTrue($visible->hasTag('phil_search.provider'));
        self::assertEquals([new Reference(ContentDocumentProvider::class), new Reference('doctrine.orm.entity_manager')], $visible->getArguments());
    }

    public function testWhatAGenreAddsIsRegisteredOnlyWhenOneAsksForIt(): void
    {
        $podcast = ['path' => 'balados', 'title' => 'Balados'];
        $ports = [
            'fields' => [GenreFields::class, CustomGenreFields::class, [new Reference(Schemas::class), new Reference(FieldValues::class)]],
            'categories' => [GenreCategories::class, TaxonomyGenreCategories::class, [new Reference(Taxonomy::class), new Reference(TaxonomyRepository::class)]],
            'opening_hours' => [GenreHours::class, LibraryGenreHours::class, []],
            'prices' => [GenrePrices::class, LibraryGenrePrices::class, []],
        ];
        $optional = array_map(static fn (string $port): Reference => new Reference($port, ContainerInterface::NULL_ON_INVALID_REFERENCE), array_column($ports, 0));

        $none = $this->load(['genres' => ['podcast' => $podcast]]);
        self::assertContainsOnlyInstancesOf(Reference::class, $none->getDefinition(GenreData::class)->getArguments());
        self::assertEquals($optional, $none->getDefinition(GenreData::class)->getArguments());
        self::assertFalse($none->hasDefinition(AssignPublishedCategories::class));

        foreach (['fields' => 'shop', 'categories' => 'shops', 'opening_hours' => true, 'prices' => true] as $option => $value) {
            $container = $this->load(['genres' => ['podcast' => $podcast, 'shop' => ['path' => 'shops', 'title' => 'Shops', $option => $value]]]);

            foreach ($ports as $other => [$port, $adapter]) {
                self::assertFalse($none->hasAlias($port), $port);
                self::assertSame($other === $option, $container->hasAlias($port), $port);
                self::assertSame($other === $option, $container->hasDefinition($adapter), $adapter);
            }

            [$port, $adapter, $arguments] = $ports[$option];
            self::assertSame($adapter, (string) $container->getAlias($port));
            self::assertEquals($arguments, $container->getDefinition($adapter)->getArguments());
            self::assertSame('fields' === $option, $container->getDefinition($adapter)->isLazy());
            self::assertSame('fields' === $option ? [['interface' => GenreFields::class]] : [], $container->getDefinition($adapter)->getTag('proxy'));
            self::assertSame('categories' === $option, $container->hasDefinition(AssignPublishedCategories::class));
            self::assertSame('prices' === $option, $container->hasDefinition(PriceLineType::class));

            if ('prices' === $option) {
                self::assertEquals([new Reference(AcceptedCurrencies::class), new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(PriceLineType::class)->getArguments());
                self::assertTrue($container->getDefinition(PriceLineType::class)->hasTag('form.type'));
            }

            if ('categories' === $option) {
                self::assertSame([['event' => 'workflow.phil_content.completed.publish']], $container->getDefinition(AssignPublishedCategories::class)->getTag('kernel.event_listener'));
                self::assertEquals([new Reference(Genres::class), new Reference(GenreCategories::class), new Reference(ContentRootRepository::class), new Reference(DimensionContentRepository::class)], $container->getDefinition(AssignPublishedCategories::class)->getArguments());
            }
        }

        self::assertEquals([new Reference('doctrine.orm.entity_manager')], $none->getDefinition(DoctrineImportedListings::class)->getArguments());
        self::assertTrue($none->getDefinition(ListingImporter::class)->isPublic());

        self::assertEquals([new Reference(Directory::class), new Reference(ImportedListings::class)], $none->getDefinition(ListingImporter::class)->getArguments());
        self::assertSame(DoctrineImportedListings::class, (string) $none->getAlias(ImportedListings::class));
    }

    /**
     * @param array{fields?: string, categories?: string, opening_hours?: bool, prices?: bool} $option
     */
    #[TestWith([['fields' => 'shop'], 'The option "fields" of a genre needs phil/custom-fields-bundle: run "composer require phil/custom-fields-bundle".'])]
    #[TestWith([['categories' => 'shops'], 'The option "categories" of a genre needs phil/taxonomy-bundle: run "composer require phil/taxonomy-bundle".'])]
    #[TestWith([['opening_hours' => true], 'The option "opening_hours" of a genre needs phil/opening-hours-bundle: run "composer require phil/opening-hours-bundle".'])]
    #[TestWith([['prices' => true], 'The option "prices" of a genre needs phil/money-bundle: run "composer require phil/money-bundle".'])]
    public function testAGenreThatNeedsABundleThatIsNotInstalledSaysWhich(array $option, string $message): void
    {
        $genre = $option + ['path' => 'shops', 'title' => 'Shops', 'fields' => null, 'categories' => null, 'opening_hours' => false, 'list_closed' => true, 'contact_details' => false, 'claims' => false, 'reports' => false, 'nearby' => false, 'listed' => false, 'contacts' => false, 'prices' => false];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);
        DirectoryServices::registerGenreData(new ContainerBuilder(), ['shop' => $genre], static fn (string $class): bool => false);
    }

    public function testTheListingsAreModeratedWhenAGenreLetsItsReadersReportThem(): void
    {
        $genre = ['path' => 'shops', 'title' => 'Shops', 'fields' => null, 'categories' => null, 'opening_hours' => false, 'list_closed' => true, 'contact_details' => false, 'claims' => false, 'reports' => false, 'nearby' => false, 'listed' => false, 'contacts' => false, 'prices' => false];
        $container = new ContainerBuilder();
        DirectoryServices::registerReports($container, ['club' => $genre], 'fr', static fn (string $class): bool => false);
        self::assertFalse($container->hasDefinition(ListingModerationTarget::class));

        $genres = ['club' => $genre, 'shop' => ['reports' => true] + $genre];
        DirectoryServices::registerReports($container, $genres, 'fr', static fn (string $class): bool => true);
        $target = $container->getDefinition(ListingModerationTarget::class);
        self::assertEquals([new Reference(Directory::class), new Reference(Genres::class), new Reference('router'), 'fr'], $target->getArguments());
        self::assertSame([ModerationServices::TARGET_TAG => [[]]], $target->getTags());

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The option "reports" of a genre needs phil/moderation-bundle: run "composer require phil/moderation-bundle".');
        DirectoryServices::registerReports(new ContainerBuilder(), $genres, 'fr', static fn (string $class): bool => false);
    }

    public function testABadConfigurationIsRefused(): void
    {
        foreach ([['genres' => ['podcast' => ['title' => 'x']]], ['genres' => ['podcast' => ['path' => '', 'title' => 'x']]], ['admin_role' => ''], ['words' => ['edit' => '']], ['words' => ['claims' => '']], ['waiting_claims' => 0], ['claim_proof_months' => 0], ['claim_proof_months' => 121], ['page_size' => 0], ['page_size' => 501]] as $config) {
            try {
                $this->load($config);
                self::fail(json_encode($config, \JSON_THROW_ON_ERROR));
            } catch (InvalidConfigurationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDoctrineAndContentAreTold(): void
    {
        $container = new ContainerBuilder();

        foreach (['doctrine', 'phil_content'] as $alias) {
            $container->registerExtension(new class($alias) extends Extension {
                public function __construct(private readonly string $alias)
                {
                }

                public function load(array $configs, ContainerBuilder $container): void
                {
                }

                public function getAlias(): string
                {
                    return $this->alias;
                }
            });
        }

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);
        $bundle = new PhilDirectoryBundle();

        self::assertSame([['roots' => [Listing::class]]], $container->getExtensionConfig('phil_content'));
        self::assertSame([[
            'orm' => ['mappings' => ['PhilDirectory' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => $bundle->getPath().'/src/Domain/Model', 'prefix' => 'Phil\DirectoryBundle\Domain\Model']]],
        ]], $container->getExtensionConfig('doctrine'));
        self::assertDirectoryExists($bundle->getPath().'/src/Domain/Model');

        $alone = new ContainerBuilder();
        $extension->prepend($alone);
        self::assertSame([[], []], [$alone->getExtensionConfig('doctrine'), $alone->getExtensionConfig('phil_content')]);
    }

    public function testTheRoutesOfEachGenre(): void
    {
        $routes = new DirectoryRoutes(new Genres([new Genre('podcast', 'balados', 'Balados'), new Genre('artist', 'artistes', 'Artistes', claims: true, nearby: true)]), ['new' => 'ajouter', 'edit' => 'modifier', 'editors' => 'redacteurs', 'history' => 'historique', 'publish' => 'publier', 'refuse' => 'refuser', 'confirm' => 'confirmer', 'claim' => 'demander', 'claims' => 'demandes', 'nearby' => 'proches']);

        self::assertTrue($routes->supports('.', 'phil_directory'));
        self::assertFalse($routes->supports('.', 'annotation'));
        self::assertFalse($routes->supports('.'));
        $collection = $routes->load('.', 'phil_directory');
        self::assertCount(22, $collection);
        $paths = [];

        foreach ($collection->all() as $name => $route) {
            if (str_starts_with($name, 'phil_directory_podcast_')) {
                $paths[substr($name, 23)] = [$route->getPath(), $route->getMethods(), $route->getDefault('_controller'), $route->getDefault('genre'), $route->getRequirements()];
            }
        }

        $uuid = ['id' => Requirement::UUID];
        self::assertSame([
            'index' => ['/balados', ['GET'], [DirectoryController::class, 'index'], 'podcast', []],
            'new' => ['/balados/ajouter', ['GET', 'POST'], [DirectoryController::class, 'new'], 'podcast', []],
            'show' => ['/balados/{slug}', ['GET'], [DirectoryController::class, 'show'], 'podcast', ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*']],
            'edit' => ['/balados/{id}/modifier', ['GET', 'POST'], [DirectoryController::class, 'edit'], 'podcast', $uuid],
            'editors' => ['/balados/{id}/redacteurs', ['GET', 'POST'], [DirectoryController::class, 'editors'], 'podcast', $uuid],
            'history' => ['/balados/{id}/historique', ['GET'], [DirectoryController::class, 'history'], 'podcast', $uuid],
            'publish' => ['/balados/{id}/publier', ['POST'], [DirectoryController::class, 'publish'], 'podcast', $uuid],
            'refuse' => ['/balados/{id}/refuser', ['POST'], [DirectoryController::class, 'refuse'], 'podcast', $uuid],
            'confirm' => ['/balados/{id}/confirmer', ['POST'], [DirectoryController::class, 'confirm'], 'podcast', $uuid],
        ], $paths);

        foreach ([
            'claims' => ['/artistes/demandes', ['GET'], ClaimController::class, []],
            'decide' => ['/artistes/demandes/{claim}', ['GET', 'POST'], ClaimController::class, ['claim' => Requirement::UUID]],
            'claim' => ['/artistes/{id}/demander', ['GET', 'POST'], ClaimController::class, $uuid],
            'nearby' => ['/artistes/proches', ['GET', 'POST'], NearbyController::class, []],
        ] as $action => [$path, $methods, $controller, $requirements]) {
            $route = $collection->get('phil_directory_artist_'.$action);
            self::assertSame([$path, $methods, [$controller, $action], 'artist', $requirements], [$route?->getPath(), $route?->getMethods(), $route?->getDefault('_controller'), $route?->getDefault('genre'), $route?->getRequirements()]);
            self::assertLessThan(array_search('phil_directory_artist_show', array_keys($collection->all()), true), array_search('phil_directory_artist_'.$action, array_keys($collection->all()), true), 'A word of the addresses is never read as a slug.');
        }

        $edit = (string) $collection->get('phil_directory_podcast_edit')?->compile()->getRegex();
        self::assertSame(
            [true, true, false, false, false],
            array_map(static fn (string $id): bool => 1 === preg_match($edit, '/balados/'.$id.'/modifier'), ['0192f0c1-5c5e-7a3b-9e1d-0123456789ab', '0192f0c1-5c5e-4a3b-8e1d-0123456789ab', '00000000-0000-0000-0000-000000000000', '0192f0c1-5c5e-7a3b-ce1d-0123456789ab', '0192F0C1-5C5E-7A3B-9E1D-0123456789AB']),
        );
        self::assertSame(['phil_directory_artist_show', 'phil_directory'], [DirectoryRoutes::name('artist', 'show'), DirectoryRoutes::TYPE]);
        self::assertSame(array_keys($collection->all())[0], 'phil_directory_podcast_index');
        self::assertSame($routes, $routes->getResolver()->resolve('.', 'phil_directory'));
        $resolver = new LoaderResolver();
        $routes->setResolver($resolver);
        self::assertSame($resolver, $routes->getResolver());
    }

    public function testTheActorAndTheVoter(): void
    {
        $tokens = new TokenStorage();
        $authorization = new AuthorizationChecker($tokens, new AccessDecisionManager([new RoleVoter()]));
        $actors = new Actors($tokens, $authorization, 'ROLE_ADMIN');

        self::assertSame([null, false], [$actors->current()->user, $actors->current()->admin]);
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null, ['ROLE_USER']), 'main', ['ROLE_USER']));
        self::assertSame(['ada', false], [$actors->current()->user, $actors->current()->admin]);
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('root', null, ['ROLE_ADMIN']), 'main', ['ROLE_ADMIN']));
        self::assertSame(['root', true], [$actors->current()->user, $actors->current()->admin]);

        $listing = new Listing();
        $listing->assign('podcast', 'ada');
        $listing->addEditor('grace');

        $directory = new ReflectionClass(Directory::class)->newInstanceWithoutConstructor();
        $voter = new ListingVoter($directory, 'ROLE_ADMIN');
        $hierarchy = new ListingVoter($directory, 'ROLE_ADMIN', new RoleHierarchy(['ROLE_SUPER' => ['ROLE_ADMIN']]));
        $token = static fn (string $user, string $role): UsernamePasswordToken => new UsernamePasswordToken(new InMemoryUser($user, null, [$role]), 'main', [$role]);

        $votes = [];

        foreach ([['ada', 'ROLE_USER'], ['grace', 'ROLE_USER'], ['bob', 'ROLE_USER'], ['root', 'ROLE_ADMIN'], ['super', 'ROLE_SUPER']] as [$user, $role]) {
            foreach ([ListingVoter::EDIT, ListingVoter::EDITORS, ListingVoter::PUBLISH] as $attribute) {
                $votes[$user][] = $voter->vote($token($user, $role), $listing, [$attribute]);
            }

            $votes[$user][] = $hierarchy->vote($token($user, $role), $listing, [ListingVoter::PUBLISH]);
        }

        $granted = VoterInterface::ACCESS_GRANTED;
        $denied = VoterInterface::ACCESS_DENIED;
        self::assertSame([
            'ada' => [$granted, $granted, $denied, $denied],
            'grace' => [$granted, $denied, $denied, $denied],
            'bob' => [$denied, $denied, $denied, $denied],
            'root' => [$granted, $granted, $granted, $granted],
            'super' => [$denied, $denied, $denied, $granted],
        ], $votes);
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token('ada', 'ROLE_USER'), $listing, ['other']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new NullToken(), new stdClass(), [ListingVoter::EDIT]));
        $reasons = static function (string $user, string $attribute) use ($voter, $token, $listing): array {
            $vote = new Vote();
            $voter->vote($token($user, 'ROLE_USER'), $listing, [$attribute], $vote);

            return $vote->reasons;
        };
        self::assertSame(['Only the author of a listing, its editors and the administrators change it.'], $reasons('bob', ListingVoter::EDIT));
        self::assertSame(['Only the author of a listing and the administrators name its editors.'], $reasons('grace', ListingVoter::EDITORS));
        self::assertSame(['Only the administrators publish a listing.'], $reasons('ada', ListingVoter::PUBLISH));
        self::assertSame([], $reasons('ada', ListingVoter::EDIT));
        self::assertSame(['phil_directory.edit', 'phil_directory.editors', 'phil_directory.publish'], [ListingVoter::EDIT, ListingVoter::EDITORS, ListingVoter::PUBLISH]);
    }

    public function testARelationJoinsDeclaredGenres(): void
    {
        $genres = ['larp' => ['path' => 'gn', 'title' => 'GN']];

        foreach ([
            ['from' => 'larp', 'to' => 'nope', 'title' => 'a', 'inverse_title' => 'b'],
            ['from' => 'nope', 'to' => 'larp', 'title' => 'a', 'inverse_title' => 'b'],
            ['from' => 'larp', 'to' => 'larp', 'inverse_title' => 'b'],
            ['from' => 'larp', 'to' => 'larp', 'title' => 'a'],
        ] as $relation) {
            try {
                $this->load(['genres' => $genres, 'relations' => ['r' => $relation]]);
                self::fail(json_encode($relation, \JSON_THROW_ON_ERROR));
            } catch (InvalidConfigurationException $invalid) {
                self::assertStringNotContainsString('larp,', $invalid->getMessage());
            }
        }

        try {
            $this->load(['relations' => ['r' => ['from' => 'larp', 'to' => 'site', 'title' => 'a', 'inverse_title' => 'b'], 's' => ['from' => 'larp', 'to' => 'other', 'title' => 'a', 'inverse_title' => 'b']]]);
            self::fail('Genres that are not declared.');
        } catch (InvalidConfigurationException $invalidConfigurationException) {
            self::assertStringContainsString('A relation joins genres of the directory; larp, site, other is not one.', $invalidConfigurationException->getMessage());
        }
    }

    public function testTheMappings(): void
    {
        $fields = static fn (CapabilityMapping $mapping): mixed => new ReflectionMethod($mapping, 'fields')->invoke($mapping);

        self::assertSame([['fieldName' => 'contact', 'type' => 'phil_contact', 'columnName' => 'contact', 'nullable' => true]], $fields(new ContactCapabilityMapping()));
        self::assertSame([['fieldName' => 'address', 'type' => 'phil_address', 'columnName' => 'address', 'nullable' => true]], $fields(new AddressCapabilityMapping()));
        self::assertSame([
            ['fieldName' => 'latitude', 'type' => 'float', 'columnName' => 'location_latitude', 'nullable' => true],
            ['fieldName' => 'longitude', 'type' => 'float', 'columnName' => 'location_longitude', 'nullable' => true],
        ], $fields(new LocationCapabilityMapping()));
        self::assertSame([['fieldName' => 'related', 'type' => 'json', 'columnName' => 'related', 'nullable' => true]], $fields(new RelatedCapabilityMapping()));
        self::assertSame(RelatedCapable::class, new RelatedCapabilityMapping()->capability());
        self::assertSame([['fieldName' => 'editedBy', 'type' => 'string', 'columnName' => 'edited_by', 'length' => 255, 'nullable' => true]], $fields(new EditedByCapabilityMapping()));
        self::assertSame([
            ContactCapable::class,
            AddressCapable::class,
            LocationCapable::class,
            EditedByCapable::class,
        ], [new ContactCapabilityMapping()->capability(), new AddressCapabilityMapping()->capability(), new LocationCapabilityMapping()->capability(), new EditedByCapabilityMapping()->capability()]);
    }

    /**
     * @param array<string, mixed>  $config
     * @param array<string, string> $bundles
     */
    private function load(array $config, ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles', $bundles);
        }

        $this->extension()->load([$config], $container);

        return $container;
    }

    public function testTheBundleRegistersTheTypesOfTheIdentifiers(): void
    {
        $container = new ContainerBuilder();
        new PhilDirectoryBundle()->build($container);

        self::assertContainsOnlyInstancesOf(CompilerPassInterface::class, $container->getCompilerPassConfig()->getBeforeOptimizationPasses());
        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (CompilerPassInterface $pass): bool => $pass instanceof IdentifierTypesPass));
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilDirectoryBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
