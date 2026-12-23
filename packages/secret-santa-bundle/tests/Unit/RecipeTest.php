<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit;

use Phil\SecretSantaBundle\PhilSecretSantaBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle and writes a configuration the bundle accepts, the Doctrine store and a
 * sealing secret of its own read from the environment.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame(['bundles', 'copy-from-recipe'], array_keys($manifest));
        self::assertSame([PhilSecretSantaBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_secret_santa.yaml');

        self::assertSame(['phil_secret_santa' => ['secret' => '%env(SECRET_SANTA_SECRET)%']], $config);

        $extension = new PhilSecretSantaBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_secret_santa']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertSame('%env(SECRET_SANTA_SECRET)%', $processed['secret']);
    }
}
