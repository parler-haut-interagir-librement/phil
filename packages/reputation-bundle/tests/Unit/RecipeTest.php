<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit;

use Phil\ReputationBundle\PhilReputationBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle with the default rules, the pages staying off.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipe(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(['bundles' => [PhilReputationBundle::class => ['all']], 'copy-from-recipe' => ['config/' => '%CONFIG_DIR%/']], $manifest);
        self::assertSame(['phil_reputation' => ['rules' => null]], Yaml::parseFile(self::RECIPE.'/config/packages/phil_reputation.yaml'));
        self::assertDirectoryDoesNotExist(self::RECIPE.'/config/routes');
    }
}
