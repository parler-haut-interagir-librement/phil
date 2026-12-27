<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit;

use Phil\SpeakersBundle\PhilSpeakersBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, configures it for one server, and says what is left to do.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundleAndSaysWhatIsLeft(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilSpeakersBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
        self::assertIsArray($manifest['env']);
        self::assertSame(['', ''], [$manifest['env']['SPEAKERS_LINK_KEY'], $manifest['env']['SPEAKERS_FEEDBACK_KEY']]);

        // Flex reads the text of the manifest only, never a post-install.txt.
        self::assertIsArray($manifest['post-install-output']);
        self::assertContainsOnlyString($manifest['post-install-output']);
        self::assertStringContainsString('rate_limit.cache_pool', implode("\n", $manifest['post-install-output']));
        self::assertFileDoesNotExist(self::RECIPE.'/post-install.txt');
    }

    public function testTheConfigurationIsForOneServer(): void
    {
        $yaml = Yaml::parseFile(self::RECIPE.'/config/packages/phil_speakers.yaml');
        self::assertIsArray($yaml);
        $extension = new PhilSpeakersBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);
        $config = new Processor()->processConfiguration($configuration, [$yaml['phil_speakers']]);

        self::assertIsArray($config['rate_limit']);
        self::assertTrue($config['rate_limit']['single_server']);
        self::assertIsArray($config['links']);
        self::assertSame(['%env(SPEAKERS_LINK_KEY)%'], $config['links']['keys']);
        self::assertSame('https://example.org/speakers/space', $config['links']['page']);
        self::assertSame(['key' => '%env(SPEAKERS_FEEDBACK_KEY)%'], array_intersect_key((array) $config['feedback'], ['key' => true]));
    }

    public function testTheRoutesAreTheBundles(): void
    {
        self::assertSame(
            ['phil_speakers' => ['resource' => '@PhilSpeakersBundle/config/routes.php', 'prefix' => '/speakers']],
            Yaml::parseFile(self::RECIPE.'/config/routes/phil_speakers.yaml'),
        );
    }
}
