<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use Phil\CurrencyDisplay\PhilCurrencyDisplayBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, writes a configuration the bundle accepts, and imports the menu's route.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilCurrencyDisplayBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_currency_display.yaml');

        self::assertSame(['phil_currency_display' => null], $config);

        $extension = new PhilCurrencyDisplayBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [[]]);

        self::assertSame(['bank_of_canada', ['CAD', 'USD', 'EUR']], [$processed['source'], $processed['offered']]);
    }

    public function testTheRecipeImportsTheRouteOfTheBundle(): void
    {
        self::assertSame(
            ['phil_currency_display' => ['resource' => '@PhilCurrencyDisplayBundle/config/routes.php', 'prefix' => '/currency', 'trailing_slash_on_root' => false]],
            Yaml::parseFile(self::RECIPE.'/config/routes/phil_currency_display.yaml'),
        );
        self::assertFileExists(__DIR__.'/../../config/routes.php');
    }
}
