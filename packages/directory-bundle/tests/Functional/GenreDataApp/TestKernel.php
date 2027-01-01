<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional\GenreDataApp;

use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Contract\PublicationSchedule;
use Phil\DirectoryBundle\Application\Contract\GenreCategories;
use Phil\DirectoryBundle\Infrastructure\Search\VisibleListings;
use Phil\DirectoryBundle\Infrastructure\Security\ListingVoter;
use Phil\DirectoryBundle\Infrastructure\Sitemap\DirectoryUrlProvider;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Extension\SecurityExtension;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;

/**
 * The application of `App`, in French and English, with the four bundles a genre takes its data from: museums have
 * fields of their own, categories and opening hours, their list leaves out the closed ones and their pages show how to
 * reach them; clubs have nothing more; people have contact cards and prices, and nobody finds their listings at first.
 * The environment `scheduled` adds the scheduled transitions and the search, on the database it is given.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string SCHEDULED = 'scheduled';

    public function __construct(
        string $environment,
        bool $debug,
        private readonly string $databaseUrl = 'sqlite:///%kernel.cache_dir%/directory.sqlite',
    ) {
        parent::__construct($environment, $debug);
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-directory-bundle-genre-data-test/'.hash('xxh128', __DIR__.$this->databaseUrl).'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-directory-bundle-genre-data-test/'.hash('xxh128', __DIR__.$this->databaseUrl).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            // A debug kernel tells robots noindex on every page; the listing's own choice is what is tested.
            'disallow_search_engine_index' => false,
            'php_errors' => ['log' => true],
            'default_locale' => 'fr',
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'form' => ['csrf_protection' => false],
            'translator' => ['default_path' => '%kernel.project_dir%/translations'],
        ]);
        $container->services()->set('logger', NullLogger::class);
        $container->extension('doctrine', [
            'dbal' => ['url' => $this->databaseUrl],
            'orm' => [],
        ]);

        if (self::SCHEDULED === $this->environment) {
            $container->services()->alias('test.visible_listings', VisibleListings::class)->public();
            // The registry the workflow handler of the scheduled transitions finds the publication workflow in.
            $container->extension('framework', ['workflows' => true]);
            $container->services()->alias('test.schedule', PublicationSchedule::class)->public();
            $container->services()->alias('test.sitemap', DirectoryUrlProvider::class)->public();
        }

        $container->extension('twig', ['strict_variables' => true]);

        // Symfony Security without its bundle: the token the tests sign in with, and the voters that decide.
        $services = $container->services();
        $services->set('security.token_storage', TokenStorage::class)->public();
        $services->set('test.role_voter', RoleVoter::class);
        $services->set('security.access.decision_manager', AccessDecisionManager::class)
            ->args([[new Reference(ListingVoter::class), new Reference('test.role_voter')]]);
        $services->set('security.authorization_checker', AuthorizationChecker::class)
            ->args([new Reference('security.token_storage'), new Reference('security.access.decision_manager')]);
        $services->set('twig.extension.security', SecurityExtension::class)
            ->args([new Reference('security.authorization_checker')])
            ->tag('twig.extension');

        $services->alias('test.contents', ContentManager::class)->public();
        $services->alias('test.categories', GenreCategories::class)->public();
        $container->extension('phil_content', ['locales' => ['fr' => [], 'en' => ['fr']]]);
        $container->extension('phil_custom_fields', ['schemas' => ['museum' => ['fields' => '%kernel.project_dir%/config/custom_fields/museum.json']]]);
        $container->extension('phil_opening_hours', ['default_timezone' => 'America/Toronto']);
        $container->extension('phil_money', ['currencies' => ['CAD', 'USD']]);
        $container->extension('phil_directory', [
            'allow_localhost' => true,
            'genres' => [
                'museum' => ['path' => 'musees', 'title' => 'Musées', 'fields' => 'museum', 'categories' => 'musees', 'opening_hours' => true, 'list_closed' => false, 'contact_details' => true, 'listed' => true],
                'club' => ['path' => 'clubs', 'title' => 'Clubs', 'nearby' => true, 'listed' => true],
                'person' => ['path' => 'personnes', 'title' => 'Personnes', 'contacts' => true, 'prices' => true],
            ],
            'relations' => ['meets_at' => ['from' => 'club', 'to' => 'museum', 'title' => 'Se réunit à', 'inverse_title' => 'Clubs']],
            'page_size' => 2,
            'words' => ['new' => 'ajouter', 'edit' => 'modifier', 'editors' => 'redacteurs', 'history' => 'historique', 'publish' => 'publier'],
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'phil_directory');
    }
}
