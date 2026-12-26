<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Fixture;

use Phil\PodcastBundle\Infrastructure\Http\RoutedPodcastUrls;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;

/**
 * The addresses of the routes of the bundle, on https://site.example/podcasts.
 */
final class Urls
{
    public static function routed(): RoutedPodcastUrls
    {
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php');
        $routes->addPrefix('/podcasts');

        return new RoutedPodcastUrls(new UrlGenerator($routes, new RequestContext(host: 'site.example', scheme: 'https')));
    }
}
