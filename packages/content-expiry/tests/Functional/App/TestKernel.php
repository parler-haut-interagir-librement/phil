<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\ToolEvents;
use LogicException;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Infrastructure\Http\ContentController;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Reviews;
use Phil\ContentExpiry\Tests\Functional\App\Entity\Article;
use Phil\ContentExpiry\Tests\Functional\App\Entity\ArticleId;
use Phil\ContentExpiry\Tests\Functional\App\Entity\Procedure;
use Phil\ContentExpiry\Tests\Functional\App\Entity\ProcedureId;
use Phil\ContentExpiry\Tests\Unit\Fixture\Logged;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application on phil/content-bundle, phil/scheduled-transitions-bundle, phil/trash-bundle and phil/audit-bundle, on
 * SQLite, whose services are those `doc/installation.md` shows. The clock stands still.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string NOW = '2027-03-01 12:00:00 UTC';

    private const string DOCUMENTATION = __DIR__.'/../../../doc/installation.md';

    private const array RECIPES = ['alert', 'button', 'checkbox', 'field', 'input', 'select', 'table'];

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
        return sys_get_temp_dir().'/phil-content-expiry-test/'.hash('xxh128', __DIR__);
    }

    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $tool = new SchemaTool($entityManager);
        $tool->dropDatabase();
        $tool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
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
     * The services of the documentation, with the voter of this application for the one it leaves to write.
     */
    private function documentedServices(): string
    {
        $documentation = (string) file_get_contents(self::DOCUMENTATION);

        if (1 !== preg_match('~```php\n(// config/services\.php\n.+?)```~s', $documentation, $example)) {
            throw new LogicException('The documentation shows no config/services.php.');
        }

        $file = self::root().'/services-'.$this->environment.'.php';
        new Filesystem()->dumpFile($file, "<?php\n\n".str_replace('App\Content\SymfonyExpiryAccess::class', '\\'.TeamAccess::class.'::class', $example[1]));

        return $file;
    }

    /**
     * The templates of the recipes, where the kit's manifests copy them.
     */
    private function installRecipes(): string
    {
        $templates = self::root().'/templates';
        $kit = array_find([__DIR__.'/../../../../ux-kit-bundle', __DIR__.'/../../../vendor/phil/ux-kit-bundle'], static fn (string $directory): bool => is_file($directory.'/manifest.json')) ?? throw new LogicException('phil/ux-kit-bundle is not installed.');

        foreach (self::RECIPES as $recipe) {
            new Filesystem()->mirror($kit.'/'.$recipe.'/templates/components', $templates.'/components/ui', options: ['override' => true]);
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
            'workflows' => true,
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'translator' => ['fallbacks' => ['en'], 'paths' => [__DIR__.'/../../../translations']],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['driver' => 'pdo_sqlite', 'path' => self::root().'/content-'.$this->environment.'.sqlite'],
            'orm' => ['mappings' => ['App' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => __DIR__.'/Entity', 'prefix' => 'Phil\ContentExpiry\Tests\Functional\App\Entity']]],
        ]);
        $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
        $container->extension('twig', [
            'default_path' => __DIR__.'/templates',
            'strict_variables' => true,
            'paths' => [$this->installRecipes() => null, __DIR__.'/../../../templates' => 'PhilContentExpiry'],
        ]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->extension('phil_content', [
            'locales' => ['fr' => [], 'fr_CA' => ['fr'], 'en' => []],
            'roots' => [Article::class, Procedure::class],
            'routes' => ['article' => 'article_show', 'procedure' => 'procedure_show'],
            'default_template' => 'page.html.twig',
        ]);

        $container->extension('phil_audit', ['serializer' => JsonSerializer::class]);

        $services = $container->services();
        $services->set('logger', Logged::class)->public();
        $services->set('clock', MockClock::class)->args([self::NOW])->public();
        $services->set(ArticleId::class)->resourceTag(IdentifierTypesPass::TAG);
        $services->set(ProcedureId::class)->resourceTag(IdentifierTypesPass::TAG);
        $services->set(SectionPipeline::class)->autoconfigure();
        $services->set(ArticleTrash::class)->autowire()->autoconfigure();
        $services->set(JsonSerializer::class);
        $services->set(TeamAccess::class);
        $services->set(Announcements::class)->autoconfigure()->public();
        $services->set(PanelsController::class)->autowire()->public()->tag('controller.service_arguments');
        $services->set(ExpirySchema::class)->autowire()->tag('doctrine.event_listener', ['event' => ToolEvents::postGenerateSchema]);
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, a bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');

        $container->import($this->documentedServices());
        $services->alias('test.contents', ContentManager::class)->public();
        $services->alias('test.store', ExpiryStore::class)->public();
        $services->alias('test.reviews', Reviews::class)->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('panels', '/panels/{kind}/{id}/{locale}')->controller(PanelsController::class);
        $routes->add('article_show', '/{_locale}/articles/{slug}')->controller(ContentController::class);
        $routes->add('procedure_show', '/{_locale}/procedures/{slug}')->controller(ContentController::class);
    }
}
