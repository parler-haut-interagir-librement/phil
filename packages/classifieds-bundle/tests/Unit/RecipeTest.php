<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit;

use Phil\ClassifiedsBundle\PhilClassifiedsBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, turned off until the application gives the two services it needs.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilClassifiedsBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testTheBundleWaitsForTheServicesOfTheApplication(): void
    {
        self::assertSame(['phil_classifieds' => ['enabled' => false]], Yaml::parseFile(self::RECIPE.'/config/packages/phil_classifieds.yaml'));
    }
}
