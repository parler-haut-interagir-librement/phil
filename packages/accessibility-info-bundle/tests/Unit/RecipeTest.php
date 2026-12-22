<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit;

use Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, imports its pages, and collects no access needs until the application
 * names a KMS; the configuration it writes is one the bundle accepts.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundleAndCopiesItsFiles(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(['bundles' => [PhilAccessibilityInfoBundle::class => ['all']], 'copy-from-recipe' => ['config/' => '%CONFIG_DIR%/']], $manifest);
        self::assertSame(['phil_accessibility_info' => ['resource' => '@PhilAccessibilityInfoBundle/config/routes.php']], Yaml::parseFile(self::RECIPE.'/config/routes/phil_accessibility_info.yaml'));
        self::assertFileExists(\dirname(__DIR__, 2).'/config/routes.php');
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_accessibility_info.yaml');
        self::assertIsArray($config);
        self::assertSame(['phil_accessibility_info'], array_keys($config));

        $extension = new PhilAccessibilityInfoBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);
        $processed = new Processor()->processConfiguration($configuration, [$config['phil_accessibility_info']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertSame(['enabled' => false, 'kms' => null, 'key_id' => null, 'sealer' => null], $processed['access_needs'], 'no access needs are collected until a KMS seals them');
    }
}
