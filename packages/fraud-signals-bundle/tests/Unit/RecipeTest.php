<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Unit;

use Phil\FraudSignalsBundle\PhilFraudSignalsBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle and writes a configuration the bundle accepts, which observes before it holds
 * anyone.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilFraudSignalsBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_fraud_signals.yaml');

        self::assertIsArray($config);
        self::assertArrayHasKey('phil_fraud_signals', $config);

        $extension = new PhilFraudSignalsBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_fraud_signals']]);

        self::assertSame(['observe' => true, 'review' => 30, 'hold' => 70, 'observing' => []], $processed['policy']);
        self::assertSame([
            'country_mismatches' => [
                ['first' => 'billing', 'second' => 'shipping', 'weight' => 25],
                ['first' => 'card', 'second' => 'billing', 'weight' => 25],
            ],
            'card_attempts' => ['enabled' => true, 'threshold' => 4, 'weight' => 40],
            'velocity' => [
                'shipping-address' => ['limit' => 3, 'window' => 86_400, 'weight' => 30],
                'ip-network' => ['limit' => 10, 'window' => 3_600, 'weight' => 20],
            ],
            'ip_lists' => [],
            'email_domain_lists' => [],
        ], $processed['signals']);
    }
}
