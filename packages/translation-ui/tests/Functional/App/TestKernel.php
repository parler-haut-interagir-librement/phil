<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Functional\App;

use Doctrine\DBAL\Logging\Middleware as LoggingMiddleware;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Override;
use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationBundle\PhilTranslationBundle;
use Phil\TranslationUi\Application\SiteDocuments;
use Phil\TranslationUi\Tests\Unit\Fixture\Logged;
use Phil\Ujo\Ujo;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * An application on phil/translation-bundle and SQLite, whose services are those `doc/installation.md` shows. The
 * environment `plain` does without the page mode,
 * `profiled` has the profiler of Symfony, and `mysql` and `postgresql` use the servers of the integration suite.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private const string PACKAGE = __DIR__.'/../../..';

    private const string DOCUMENTATION = self::PACKAGE.'/doc/installation.md';

    private const array RECIPES = ['alert', 'badge', 'button', 'checkbox', 'field', 'pagination', 'table', 'textarea'];

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return self::root().'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return self::root().'/log';
    }

    public static function root(): string
    {
        return sys_get_temp_dir().'/phil-translation-ui-test/'.hash('xxh128', __DIR__);
    }

    /**
     * The tables empty.
     */
    public function reset(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $tool = new SchemaTool($entityManager);
        $tool->dropDatabase();
        $tool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
    }

    /**
     * The catalogue files, which the environment `commands` writes to.
     */
    public function catalogues(): string
    {
        return 'commands' === $this->environment ? self::root().'/translations' : __DIR__.'/translations';
    }

    /**
     * What `cache:clear` does.
     */
    public function clearCache(): void
    {
        new Filesystem()->remove($this->getCacheDir());
    }

    public function resetCatalogues(): void
    {
        $files = new Filesystem();
        $files->remove($this->catalogues());
        $files->mirror(__DIR__.'/translations', $this->catalogues());
    }

    /**
     * The services are read again when the page that shows them changes.
     */
    #[Override]
    protected function build(ContainerBuilder $container): void
    {
        $container->addResource(new FileResource(self::DOCUMENTATION));
    }

    /**
     * The `config/services.yaml` of the documentation, with the paths and the policy of this application.
     */
    private function documentedServices(): string
    {
        if (1 !== preg_match('~```yaml\n(# config/services\.yaml\n.+?)```~s', (string) file_get_contents(self::DOCUMENTATION), $example)) {
            throw new LogicException('The documentation shows no config/services.yaml.');
        }

        $services = strtr($example[1], ['../vendor/phil/translation-ui' => (string) realpath(self::PACKAGE), 'App\\Translation\\TeamTranslationPolicy' => TeamTranslationPolicy::class]);

        if ('plain' === $this->environment) {
            $services = (string) preg_replace('~^.*page_mode\.php.*$~m', '', $services);
        }

        $file = self::root().'/services-'.$this->environment.'.yaml';
        new Filesystem()->dumpFile($file, $services);

        return $file;
    }

    /**
     * A real server in the environment of its name, SQLite in the others.
     */
    private function database(): string
    {
        return match ($this->environment) {
            'mysql' => '%env(PHIL_TEST_MYSQL_URL)%',
            'postgresql' => '%env(PHIL_TEST_POSTGRESQL_URL)%',
            default => 'pdo-sqlite:///'.self::root().'/segments-'.$this->environment.'.sqlite',
        };
    }

    /**
     * The templates of the recipes, where the kit's manifests copy them, their names prefixed as `ux:install` does.
     */
    private function installRecipes(): string
    {
        $templates = self::root().'/templates';
        $kit = array_find([self::PACKAGE.'/../ux-kit-bundle', self::PACKAGE.'/vendor/phil/ux-kit-bundle'], static fn (string $directory): bool => is_file($directory.'/manifest.json')) ?? throw new LogicException('phil/ux-kit-bundle is not installed.');

        foreach (self::RECIPES as $recipe) {
            new Filesystem()->mirror($kit.'/'.$recipe.'/templates/components', $templates.'/components/ui', options: ['override' => true]);
        }

        foreach (Finder::create()->files()->in($templates) as $copy) {
            new Filesystem()->dumpFile($copy->getPathname(), (string) preg_replace('~(</?twig:)(?=[A-Z])~', '$1ui:', $copy->getContents()));
        }

        return $templates;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr', 'ar'],
            'set_locale_from_accept_language' => true,
            'session' => ['storage_factory_id' => 'browser' === $this->environment ? 'session.storage.factory.native' : 'session.storage.factory.mock_file'],
            'translator' => ['fallbacks' => ['en'], 'default_path' => $this->catalogues(), 'paths' => [self::PACKAGE.'/translations']],
            ...('profiled' === $this->environment ? ['profiler' => ['collect' => true]] : []),
        ]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['team' => ['memory' => ['users' => [
                'lead' => ['password' => 'test', 'roles' => ['ROLE_LEAD']],
                'french' => ['password' => 'test', 'roles' => ['ROLE_TRANSLATE_FR']],
                'reader' => ['password' => 'test', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => ['lazy' => true, 'http_basic' => null]],
        ]);
        $container->extension('doctrine', ['dbal' => ['url' => $this->database()], 'orm' => []]);
        $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
        $container->extension('twig', [
            'default_path' => __DIR__.'/templates',
            'strict_variables' => true,
            'paths' => [$this->installRecipes() => null, self::PACKAGE.'/templates' => 'PhilTranslationUi', self::PACKAGE.'/assets/styles' => 'styles'],
        ]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->extension('phil_translation', ['sources' => SiteDocuments::class, 'policy' => TeamTranslationPolicy::class, 'variants' => ['fr-CA']]);

        $services = $container->services();
        $services->set('logger', Logged::class)->public();
        $services->set('clock', MockClock::class)->args(['2027-03-01 12:00:00 UTC'])->public();
        $services->set(QueryLog::class)->public();
        $services->set(LoggingMiddleware::class)->args([service(QueryLog::class)])->tag('doctrine.middleware');
        $services->set(Ujo::class);
        $services->set(TeamTranslationPolicy::class)->autowire();
        $services->set(ArticleDocuments::class)->autoconfigure();
        $services->set(SiteController::class)->autowire()->public()->tag('controller.service_arguments');
        $services->alias('test.translations', Translations::class)->public();
        $services->alias('test.fragments', 'twig.cache')->public();
        $services->alias('test.policy', TranslationPolicy::class)->public();

        $container->import($this->documentedServices());
        $container->parameters()->set('phil_translation_ui.layout', 'layout.html.twig');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(self::PACKAGE.'/config/routes.php')->prefix('/admin/translations');
        $routes->import(\dirname((string) new ReflectionClass(PhilTranslationBundle::class)->getFileName(), 2).'/config/routes.php')->prefix('/translate');
        $routes->add('site_page', '/{_locale}/page')->controller([SiteController::class, 'page'])->requirements(['_locale' => 'en|fr']);
        $routes->add('site_stateless', '/{_locale}/stateless')->controller([SiteController::class, 'page'])->requirements(['_locale' => 'en|fr'])->stateless();
        $routes->add('site_fragment', '/{_locale}/fragment/{key}')->controller([SiteController::class, 'fragment']);
        $routes->add('site_cached', '/{_locale}/cached')->controller([SiteController::class, 'cached']);
        $routes->add('site_export', '/{_locale}/export.{type}')->controller([SiteController::class, 'export']);
        $routes->add('site_sent', '/{_locale}/sent')->controller([SiteController::class, 'sent']);
    }
}
