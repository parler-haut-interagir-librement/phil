<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle\Tests\Unit;

use Phil\IndexnowBundle\PhilIndexnowBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, asks for the key in the environment, writes a configuration the bundle
 * accepts — submitting in production only — and imports the key file's route.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundleAndAsksForTheKey(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilIndexnowBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
        self::assertIsArray($manifest['env']);
        self::assertSame('', $manifest['env']['INDEXNOW_KEY']);
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_indexnow.yaml');

        self::assertIsArray($config);
        self::assertIsArray($config['phil_indexnow']);
        self::assertIsArray($config['when@test']);
        self::assertIsArray($config['when@test']['phil_indexnow']);
        self::assertSame([['host' => 'example.org', 'key' => '%env(INDEXNOW_KEY)%']], $config['phil_indexnow']['sites']);
        self::assertSame(['phil_indexnow' => ['enabled' => false]], $config['when@dev']);
        self::assertSame(['phil_indexnow' => ['enabled' => false]], $config['when@test']);

        $processed = $this->process($config['phil_indexnow'], $config['when@test']['phil_indexnow']);

        self::assertFalse($processed['enabled']);
        self::assertSame([['host' => 'example.org', 'key' => '%env(INDEXNOW_KEY)%', 'key_location' => null]], $processed['sites']);
    }

    /**
     * The example of doc/testing.md, loaded after the configuration of the recipe: its site takes the place of the
     * recipe's, whose key is empty in a test.
     */
    #[TestWith(['doc/testing.md'])]
    #[TestWith(['doc/fr/testing.md'])]
    public function testTheSitesOfAnEnvironmentReplaceThoseOfTheRecipe(string $document): void
    {
        $recipe = Yaml::parseFile(self::RECIPE.'/config/packages/phil_indexnow.yaml');
        self::assertIsArray($recipe);
        self::assertSame(1, preg_match('/```yaml\n(.+?)```/s', (string) file_get_contents(__DIR__.'/../../'.$document), $example));
        $test = Yaml::parse($example[1]);
        self::assertIsArray($test);

        $processed = $this->process($recipe['phil_indexnow'], $test['phil_indexnow']);

        self::assertTrue($processed['enabled']);
        self::assertSame([['host' => 'example.org', 'key' => '0123456789abcdef', 'key_location' => null]], $processed['sites']);
        self::assertIsArray($test['services']);
        self::assertArrayHasKey('test.indexnow_client', $test['services']);
    }

    public function testTheRecipeImportsTheRouteOfTheBundle(): void
    {
        self::assertSame(
            ['phil_indexnow' => ['resource' => '@PhilIndexnowBundle/config/routes.php']],
            Yaml::parseFile(self::RECIPE.'/config/routes/phil_indexnow.yaml'),
        );
        self::assertFileExists(__DIR__.'/../../config/routes.php');
    }

    /**
     * @return array<array-key, mixed>
     */
    private function process(mixed ...$configs): array
    {
        $extension = new PhilIndexnowBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        return new Processor()->processConfiguration($configuration, $configs);
    }
}
