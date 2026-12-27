<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit;

use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\PhilEditorialCalendarBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle on its defaults, imports its routes and shows the access rule of the stream.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundleOnItsDefaultsAndImportsItsRoutes(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(['bundles' => [PhilEditorialCalendarBundle::class => ['all']], 'copy-from-recipe' => ['config/' => '%CONFIG_DIR%/']], $manifest);
        self::assertSame(['phil_editorial_calendar' => null], Yaml::parseFile(self::RECIPE.'/config/packages/phil_editorial_calendar.yaml'));
        self::assertSame(['phil_editorial_calendar' => ['resource' => '@PhilEditorialCalendarBundle/config/routes.php', 'prefix' => '/admin/calendar']], Yaml::parseFile(self::RECIPE.'/config/routes/phil_editorial_calendar.yaml'));
        self::assertFileExists(\dirname(__DIR__, 2).'/config/routes.php');
    }

    public function testTheAccessRuleItShowsOpensTheStreamAndNoPage(): void
    {
        $routes = (string) file_get_contents(self::RECIPE.'/config/routes/phil_editorial_calendar.yaml');
        self::assertSame(1, preg_match("/path: '([^']+)', roles: PUBLIC_ACCESS/", $routes, $rule));
        self::assertSame('^/admin/calendar/feed/'.EditorialFeeds::PATTERN.'\.ics$', $rule[1]);

        $opened = static fn (string $path): bool => 1 === preg_match('{'.$rule[1].'}', $path);
        self::assertTrue($opened('/admin/calendar/feed/'.str_repeat('a0', 32).'.ics'));
        self::assertFalse($opened('/admin/calendar/feed'));
        self::assertFalse($opened('/admin/calendar'));
    }
}
