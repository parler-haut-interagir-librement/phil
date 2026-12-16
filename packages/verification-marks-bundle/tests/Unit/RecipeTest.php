<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit;

use Phil\VerificationMarksBundle\PhilVerificationMarksBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, writes a configuration the bundle accepts with the hourly rechecks, and
 * mounts the pages under /verification.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilVerificationMarksBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_verification_marks.yaml');

        self::assertSame(['phil_verification_marks' => ['recheck' => ['schedule' => ['enabled' => true]]]], $config);

        $extension = new PhilVerificationMarksBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_verification_marks']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertEquals(['after' => 'P30D', 'grace' => 'P14D', 'batch' => 100, 'schedule' => ['enabled' => true, 'every' => '1 hour', 'time' => '03:00']], $processed['recheck']);
    }

    public function testTheRoutesAreTheBundles(): void
    {
        self::assertSame(
            ['phil_verification_marks' => ['resource' => '@PhilVerificationMarksBundle/config/routes.php', 'prefix' => '/verification']],
            Yaml::parseFile(self::RECIPE.'/config/routes/phil_verification_marks.yaml'),
        );
        self::assertFileExists(__DIR__.'/../../config/routes.php');
    }
}
