<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\LivePreviewBundle\Tests\Functional\App\Entity\Article;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\NoteTarget;
use Phil\UxKitBundle\PhilUxKitBundle;
use Psr\Log\NullLogger;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * An application that edits articles. `test` asks for the right to edit, `read` for the right to read, and `browser`
 * is `test` for the browser suite. `stimulus` is `test` in a project with a `vendor` directory. `minimal` has neither Symfony Security, Doctrine, Stimulus nor AssetMapper.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    #[Override]
    public function getProjectDir(): string
    {
        return 'stimulus' === $this->environment ? self::root().'/project' : __DIR__;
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
        return sys_get_temp_dir().'/phil-live-preview-bundle-test/'.hash('xxh128', __DIR__);
    }

    /**
     * Creates the table again, with an article of ada, whose identifier is 1.
     */
    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $tool = new SchemaTool($entityManager);
        $tool->dropDatabase();
        $tool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $article = new Article();
        $article->title = 'A saved title';
        $article->body = '<p>The saved body</p>';
        $article->editor = 'ada';

        $entityManager->persist($article);
        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * The templates of the recipes, where the manifests of the kit copy them.
     */
    private function installRecipes(): string
    {
        $templates = self::root().'/templates';
        $kit = \dirname((string) new ReflectionClass(PhilUxKitBundle::class)->getFileName(), 2);

        foreach (['button', 'select'] as $recipe) {
            new Filesystem()->mirror($kit.'/'.$recipe.'/templates/components', $templates.'/components/ui', options: ['override' => true]);
        }

        return $templates;
    }

    private function getConfigDir(): string
    {
        return __DIR__.'/config';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $full = 'minimal' !== $this->environment;
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'set_content_language_from_locale' => true,
            'translator' => ['fallbacks' => ['en']],
            'assets' => $full,
            'form' => $full,
            'session' => $full ? ['storage_factory_id' => 'browser' === $this->environment ? 'session.storage.factory.native' : 'session.storage.factory.mock_file'] : false,
        ]);
        $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
        $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipes()]]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->defaults()->autowire()->autoconfigure();
        $services->set(NoteTarget::class);

        if (!$full) {
            $container->extension('phil_live_preview', ['checks' => ['accessibility' => false]]);

            return;
        }

        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => self::root().'/articles-'.$this->environment.'.sqlite'], 'orm' => ['mappings' => ['App' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => __NAMESPACE__.'\Entity', 'is_bundle' => false]]]]);
        $user = ['password' => 'secret', 'roles' => ['ROLE_USER']];
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['people' => ['memory' => ['users' => ['ada' => $user, 'bob' => $user]]]],
            'firewalls' => ['main' => ['provider' => 'people', 'form_login' => ['login_path' => '/login', 'check_path' => '/login', 'default_target_path' => '/admin/articles/1'], 'logout' => ['path' => '/logout']]],
            'access_control' => 'browser' === $this->environment ? [['path' => '^/admin', 'roles' => 'ROLE_USER']] : [],
        ]);

        $services->set(ArticleRepository::class)->tag('doctrine.repository_service');
        $services->set(ArticleType::class);
        $services->set(ArticleVoter::class);
        $services->set(ArticlePreview::class);
        $services->set(Pages::class)->public()->tag('controller.service_arguments');

        if ('read' === $this->environment) {
            $container->extension('phil_live_preview', ['attribute' => 'VIEW']);
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilLivePreviewBundle/config/routes.php')->prefix('/admin/_preview');

        if ('minimal' !== $this->environment) {
            $routes->add('edit', '/admin/articles/{id}')->controller([Pages::class, 'edit'])->defaults(['id' => null]);
            $routes->add('login', '/login')->controller([Pages::class, 'login']);
        }
    }
}
