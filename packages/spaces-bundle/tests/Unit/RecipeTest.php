<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit;

use Phil\SpacesBundle\PhilSpacesBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, without a module, and imports its routes.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipe(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(['bundles' => [PhilSpacesBundle::class => ['all']], 'copy-from-recipe' => ['config/' => '%CONFIG_DIR%/']], $manifest);
        self::assertSame(['phil_spaces' => ['modules' => []]], Yaml::parseFile(self::RECIPE.'/config/packages/phil_spaces.yaml'));
        self::assertSame(['phil_spaces' => ['resource' => '@PhilSpacesBundle/config/routes.php', 'prefix' => '/spaces']], Yaml::parseFile(self::RECIPE.'/config/routes/phil_spaces.yaml'));
        self::assertFileExists(\dirname(__DIR__, 2).'/config/routes.php');
    }
}
