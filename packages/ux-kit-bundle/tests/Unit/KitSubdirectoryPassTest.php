<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use Phil\UxKitBundle\Application\RecipeNames;
use Phil\UxKitBundle\Infrastructure\DependencyInjection\KitSubdirectoryPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(KitSubdirectoryPass::class)]
final class KitSubdirectoryPassTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, array<string, array<string>|string|null>, string}>
     */
    public static function subdirectories(): iterable
    {
        $parameter = '.ux_toolkit.components.subdirectory';

        yield 'neither says one' => [null, [], ''];
        yield 'the Toolkit has none' => [null, [$parameter => null], ''];
        yield 'the Toolkit gives something else than a text' => [null, [$parameter => ['ui']], ''];
        yield 'the Toolkit says it' => [null, [$parameter => 'ui'], 'ui'];
        yield 'the kit says it' => ['kit', [], 'kit'];
        yield 'the kit wins' => ['kit', [$parameter => 'ui'], 'kit'];
        yield 'the kit says the directory itself' => ['', [$parameter => 'ui'], ''];
    }

    /**
     * @param array<string, array<string>|string|null> $parameters
     */
    #[DataProvider('subdirectories')]
    public function testTheSubdirectoryIsThatOfTheToolkitUnlessTheKitSaysIt(?string $configured, array $parameters, string $expected): void
    {
        $container = new ContainerBuilder();
        $container->register(RecipeNames::class)->setArguments([$configured]);

        foreach ($parameters as $name => $value) {
            $container->setParameter($name, $value);
        }

        new KitSubdirectoryPass()->process($container);

        self::assertSame($expected, $container->getDefinition(RecipeNames::class)->getArgument(0));
    }
}
