<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Tests\Functional\App;

use Override;
use Phil\Url\PublicSuffixList;
use Phil\Url\TrustedRedirects;
use Phil\UrlBundle\Application\LocaleOrigins;
use Phil\UrlBundle\Tests\Unit\Fixtures\PageLink;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application as small as the bundle needs: FrameworkBundle with forms, the validator and the translator in
 * `fr_CA`; DoctrineBundle on SQLite with a `Shop` that keeps its website and its social page; TwigBundle; a trusted
 * origin, a public suffix list, a domain per language and a kind of link of its own.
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
        return sys_get_temp_dir().'/phil-url-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-url-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'default_locale' => 'fr_CA',
            'form' => ['csrf_protection' => false],
            'validation' => true,
            'translator' => ['fallbacks' => ['fr']],
        ]);

        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => [
                'mappings' => [
                    'App' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__.'/Entity',
                        'prefix' => 'Phil\UrlBundle\Tests\Functional\App\Entity',
                    ],
                ],
            ],
        ]);

        $container->extension('twig', ['strict_variables' => true]);

        $container->extension('phil_url', [
            'trusted_origins' => ['https://shop.example.com'],
            'public_suffix_list' => __DIR__.'/public_suffix_list.dat',
            'locale_origins' => ['fr' => 'https://exemple.ca', 'en' => 'https://example.ca'],
            'link' => ['strip_tracking' => true],
        ]);

        // A kind of link of the application, autoconfigured into LinkType.
        $container->services()->set(PageLink::class)->autoconfigure();

        foreach ([TrustedRedirects::class, PublicSuffixList::class, LocaleOrigins::class] as $service) {
            $container->services()->alias('test.'.$service, $service)->public();
        }

        // The form factory, for the tests to build forms with.
        $container->services()->alias('test.form.factory', 'form.factory')->public();
    }
}
