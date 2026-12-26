<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit;

use Phil\PodcastBundle\PhilPodcastBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, with its routes and its configuration.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string ROOT = __DIR__.'/../..';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::ROOT.'/recipe/0.1/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilPodcastBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testItsFilesNameWhatTheBundleHas(): void
    {
        self::assertSame(['phil_podcast' => null], Yaml::parseFile(self::ROOT.'/recipe/0.1/config/packages/phil_podcast.yaml'));
        self::assertSame(['phil_podcast' => ['resource' => '@PhilPodcastBundle/config/routes.php', 'prefix' => '/podcasts']], Yaml::parseFile(self::ROOT.'/recipe/0.1/config/routes/phil_podcast.yaml'));
        self::assertFileExists(self::ROOT.'/config/routes.php');
    }
}
