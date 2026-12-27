<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\LocaleBundle\Application\Contract\CurrentAccount;
use Phil\LocaleBundle\Domain\Event\LocaleChosen;
use Phil\LocaleBundle\Domain\Repository\AccountLocaleRepository;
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
 * A site in French and in English. `test` has an address without a language, addresses that name one, translated ones and
 * an account; `lazy` is `test` behind a lazy firewall. `hosts` gives each language its own host, one from the
 * environment. `managers` has two entity managers. `loose` lets the router generate an address its requirements refuse.
 * `browser` and `domains` are `test` and `hosts` for the browser suite. `ported` answers the two ports of the account itself. `minimal` has neither Doctrine nor Symfony Security.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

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
        return sys_get_temp_dir().'/phil-locale-bundle-test/'.hash('xxh128', __DIR__);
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
     * The templates of the recipes, where the manifests of the kit copy them.
     */
    private function installRecipes(): string
    {
        $templates = self::root().'/templates';
        $kit = \dirname((string) new ReflectionClass(PhilUxKitBundle::class)->getFileName(), 2);

        foreach (['alert', 'button', 'link'] as $recipe) {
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
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true, 'strict_requirements' => 'loose' !== $this->environment],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'translator' => ['fallbacks' => ['en']],
            'session' => ['storage_factory_id' => \in_array($this->environment, ['browser', 'domains'], true) ? 'session.storage.factory.native' : 'session.storage.factory.mock_file'],
        ]);
        $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui')->set('env(ENGLISH_HOST)', 'en.example');
        $container->extension('twig', ['strict_variables' => true, 'default_path' => __DIR__.'/templates', 'paths' => [$this->installRecipes()]]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(Pages::class)->public()->autowire()->tag('controller.service_arguments');
        $services->set(ChoiceListener::class)->public()->tag('kernel.event_listener', ['event' => LocaleChosen::class]);

        [$french, $english] = match ($this->environment) {
            'hosts' => ['fr.example', '%env(ENGLISH_HOST)%'],
            'domains' => ['fr.localhost', 'en.localhost'],
            default => [null, null],
        };
        $container->extension('phil_locale', [
            'locales' => [
                'fr' => ['formats' => ['fr_FR', 'fr_CA'], 'host' => $french],
                'en' => ['formats' => ['en_US', 'en_CA'], 'host' => $english],
            ],
            'x_default' => ['home' => 'start'],
        ]);

        if ('minimal' === $this->environment) {
            return;
        }

        $dbal = ['driver' => 'pdo_sqlite', 'path' => self::root().'/'.$this->environment.'.sqlite'];
        $container->extension('doctrine', 'managers' === $this->environment
            ? ['dbal' => ['connections' => ['main' => $dbal, 'other' => $dbal]], 'orm' => ['default_entity_manager' => 'main', 'entity_managers' => ['other' => ['connection' => 'other'], 'main' => ['connection' => 'main']]]]
            : ['dbal' => $dbal, 'orm' => []]);
        $user = ['password' => 'secret', 'roles' => ['ROLE_USER']];
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['people' => ['memory' => ['users' => ['ada' => $user]]]],
            'firewalls' => ['main' => ['lazy' => 'lazy' === $this->environment, 'provider' => 'people']],
            'access_control' => [['path' => '^/secret', 'roles' => 'ROLE_ADMIN']],
        ]);

        if ('ported' === $this->environment) {
            $container->extension('phil_locale', ['account_table' => false]);
            $services->set(OwnPorts::class)->public();
            $services->alias(AccountLocaleRepository::class, OwnPorts::class);
            $services->alias(CurrentAccount::class, OwnPorts::class);
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilLocaleBundle/config/routes.php')->prefix('/locale');
        $page = [Pages::class, 'page'];
        $routes->add('start', '/')->controller($page);
        $routes->add('home', '/{_locale}')->controller($page)->requirements(['_locale' => 'fr|en']);
        $routes->add('about', ['fr' => '/fr/a-propos', 'en' => '/en/about'])->controller($page);
        $routes->add('plain', '/plain')->controller($page);
        $routes->add('fixed', '/fixed')->controller($page)->defaults(['_locale' => 'fr']);
        $routes->add('french', '/{_locale}/french-only')->controller($page)->requirements(['_locale' => 'fr']);
        $routes->add('secret', '/secret')->controller($page);
        $routes->add('missing', '/{_locale}/missing')->controller([Pages::class, 'missing']);
        $routes->add('shop', '/shop')->controller($page)->host('shop.example');
    }
}
