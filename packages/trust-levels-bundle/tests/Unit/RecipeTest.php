<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit;

use Phil\TrustLevelsBundle\PhilTrustLevelsBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, reads the key of the pseudonyms from the environment, and writes a
 * configuration the bundle accepts, the default ladder evaluated every day.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundleWithTheKeyOfThePseudonyms(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame(['bundles', 'copy-from-recipe', 'env'], array_keys($manifest));
        self::assertSame([PhilTrustLevelsBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
        self::assertIsArray($manifest['env']);
        self::assertSame(['TRUST_PSEUDONYMS_KEY' => ''], array_filter($manifest['env'], static fn (string $key): bool => !str_starts_with($key, '#'), \ARRAY_FILTER_USE_KEY));
        self::assertDirectoryDoesNotExist(self::RECIPE.'/config/routes');
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_trust_levels.yaml');

        self::assertSame(['phil_trust_levels' => [
            'evaluation' => ['schedule' => ['enabled' => true]],
            'pseudonyms' => ['key' => '%env(TRUST_PSEUDONYMS_KEY)%'],
        ]], $config);

        $extension = new PhilTrustLevelsBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_trust_levels']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertNull($processed['ladder']);
        self::assertIsArray($processed['evaluation']);
        self::assertSame(['enabled' => true, 'every' => '1 day', 'time' => '03:00'], $processed['evaluation']['schedule']);
        self::assertIsArray($processed['pseudonyms']);
        self::assertSame('%env(TRUST_PSEUDONYMS_KEY)%', $processed['pseudonyms']['key']);
    }
}
