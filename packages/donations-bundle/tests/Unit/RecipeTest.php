<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit;

use Phil\DonationsBundle\Application\ConfiguredFunds;
use Phil\DonationsBundle\PhilDonationsBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe an installation runs, checked against the bundle.
 */
#[CoversClass(PhilDonationsBundle::class)]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilDonationsBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testTheConfigurationIsReadAsItIsThenWithItsExample(): void
    {
        $yaml = (string) file_get_contents(self::RECIPE.'/config/packages/phil_donations.yaml');

        self::assertSame([], $this->funds($yaml));
        self::assertSame(['general'], array_keys($this->funds((string) preg_replace('/^    # (?=    |funds:)/m', '    ', $yaml))));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function funds(string $yaml): array
    {
        $config = Yaml::parse($yaml);
        self::assertIsArray($config);
        $options = $config['phil_donations'] ?? [];
        self::assertIsArray($options);
        $container = new ContainerBuilder();
        new PhilDonationsBundle()->getContainerExtension()?->load([$options], $container);
        $funds = $container->getDefinition(ConfiguredFunds::class)->getArgument(0);
        self::assertIsArray($funds);

        return $funds;
    }
}
