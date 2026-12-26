<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit;

use Phil\BookingBundle\PhilBookingBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, turns the page on without a type, and mounts it under /booking.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilBookingBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testThePageIsOnFromTheInstallation(): void
    {
        $yaml = (string) file_get_contents(self::RECIPE.'/config/packages/phil_booking.yaml');
        $page = $this->processed($yaml)['page'];

        self::assertIsArray($page);
        self::assertSame([true, []], [$page['enabled'], $page['types']]);

        // What is commented out is taken as it is written.
        $whole = $this->processed((string) preg_replace('/^    # (?=    |appointment_types:)/m', '    ', $yaml));
        self::assertIsArray($whole['page']);
        self::assertIsArray($whole['appointment_types']);
        self::assertSame([['consultation'], ['consultation']], [array_keys((array) $whole['page']['types']), array_keys($whole['appointment_types'])]);
    }

    public function testTheRoutesAreTheBundles(): void
    {
        self::assertSame(
            ['phil_booking' => ['resource' => '@PhilBookingBundle/config/routes.php', 'prefix' => '/booking']],
            Yaml::parseFile(self::RECIPE.'/config/routes/phil_booking.yaml'),
        );
        self::assertFileExists(__DIR__.'/../../config/routes.php');
    }

    /**
     * @return array<array-key, mixed>
     */
    private function processed(string $yaml): array
    {
        $config = Yaml::parse($yaml);
        self::assertIsArray($config);
        $extension = new PhilBookingBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        return new Processor()->processConfiguration($configuration, [$config['phil_booking']]);
    }
}
