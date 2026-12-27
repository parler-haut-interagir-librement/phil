<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;

/**
 * The routes of the package, as an application imports them.
 */
final class Router
{
    public static function urls(): UrlGenerator
    {
        return new UrlGenerator(new PhpFileLoader(new FileLocator())->load(\dirname(__DIR__, 3).'/config/routes.php'), new RequestContext());
    }
}
