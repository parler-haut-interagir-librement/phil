<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit;

use Phil\DelegatedAccountsBundle\PhilDelegatedAccountsBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle and keeps both stores on the default DBAL connection.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundleAndCopiesItsConfiguration(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(['bundles' => [PhilDelegatedAccountsBundle::class => ['all']], 'copy-from-recipe' => ['config/' => '%CONFIG_DIR%/']], $manifest);
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_delegated_accounts.yaml');
        self::assertSame(['phil_delegated_accounts' => ['store' => 'dbal', 'acting_store' => 'dbal']], $config);

        $extension = new PhilDelegatedAccountsBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertNotNull($configuration);
        $processed = new Processor()->processConfiguration($configuration, [$config['phil_delegated_accounts']]);

        self::assertIsArray($processed['dbal']);
        self::assertSame(['default', 'phil_delegation', 'phil_delegation_session'], array_values($processed['dbal']));
        self::assertSame(['account.erase', 'identity.sign-in', 'payment'], $processed['withheld_rights']);
    }
}
