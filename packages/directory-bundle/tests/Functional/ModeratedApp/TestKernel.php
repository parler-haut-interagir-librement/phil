<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional\ModeratedApp;

use FilesystemIterator;
use Override;
use Phil\ModerationBundle\Application\Contract\CurrentMember;
use Psr\Log\NullLogger;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * An application whose readers report the listings of a genre, with `phil/moderation-bundle` and the recipes of the kit
 * its report form calls.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private const array RECIPES = ['button', 'field', 'select', 'textarea'];

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->root().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-directory-bundle-moderated-test/'.hash('xxh128', __DIR__);
    }

    /**
     * The templates of the recipes, where the manifests of the kit copy them.
     */
    private function installRecipes(): string
    {
        $kit = array_find(
            [__DIR__.'/../../../../ux-kit-bundle', __DIR__.'/../../../vendor/phil/ux-kit-bundle'],
            static fn (string $directory): bool => is_file($directory.'/manifest.json'),
        ) ?? __DIR__;

        foreach (self::RECIPES as $recipe) {
            $source = $kit.'/'.$recipe.'/templates/components';

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
                \assert($file instanceof SplFileInfo);
                $copy = $this->root().'/templates/components/ui'.substr($file->getPathname(), \strlen($source));

                if (!is_dir(\dirname($copy))) {
                    mkdir(\dirname($copy), recursive: true);
                }

                copy($file->getPathname(), $copy);
            }
        }

        return $this->root().'/templates';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'disallow_search_engine_index' => false,
            'php_errors' => ['log' => true],
            'default_locale' => 'fr',
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'form' => true,
            'translator' => ['fallbacks' => ['fr']],
        ]);
        $container->services()->set('logger', NullLogger::class);
        $container->services()->set(CurrentMember::class, SignedInMember::class)->args([service('security.token_storage')]);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/directory.sqlite'], 'orm' => []]);
        $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipes()]]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['people' => ['memory' => ['users' => ['grace' => ['password' => 'p', 'roles' => ['ROLE_USER']]]]]],
            'firewalls' => ['main' => ['http_basic' => null, 'provider' => 'people', 'stateless' => true]],
        ]);
        $container->extension('phil_content', ['locales' => ['fr' => []]]);
        $container->extension('phil_moderation', ['reasons' => ['outdated', 'other'], 'roles' => [['name' => 'moderator', 'attribute' => 'ROLE_MODERATOR']]]);
        $container->extension('phil_directory', [
            'allow_localhost' => true,
            'genres' => [
                'shop' => ['path' => 'commerces', 'title' => 'Commerces', 'reports' => true],
                'club' => ['path' => 'clubs', 'title' => 'Clubs'],
            ],
            'relations' => ['meets_at' => ['from' => 'club', 'to' => 'shop', 'title' => 'Se réunit à', 'inverse_title' => 'Clubs']],
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilModerationBundle/config/routes/report.php')->prefix('/moderation');
        $routes->import('.', 'phil_directory');
    }
}
