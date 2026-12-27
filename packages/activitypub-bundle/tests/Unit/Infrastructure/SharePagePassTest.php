<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use LogicException;
use Phil\ActivitypubBundle\Infrastructure\DependencyInjection\SharePagePass;
use Phil\ActivitypubBundle\Infrastructure\Http\ShareController;
use Phil\ActivitypubBundle\PhilActivitypubBundle;
use Phil\UxKitBundle\Application\RecipeNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(SharePagePass::class)]
final class SharePagePassTest extends TestCase
{
    private const array NEEDS = ['twig', 'translator', 'ux.twig_component.component_factory', RecipeNames::class];

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function incomplete(): iterable
    {
        yield 'Twig' => [['twig'], 'symfony/twig-bundle'];
        yield 'the translator' => [['translator'], 'symfony/translation'];
        yield 'Twig Component' => [['ux.twig_component.component_factory'], 'symfony/ux-twig-component'];
        yield 'the kit' => [[RecipeNames::class], 'phil/ux-kit-bundle'];
        yield 'two of them' => [['twig', RecipeNames::class], 'symfony/twig-bundle, phil/ux-kit-bundle'];
    }

    /**
     * @param list<string> $missing
     */
    #[DataProvider('incomplete')]
    public function testTheBuildStopsWhenThePageCannotBeDrawn(array $missing, string $packages): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('"phil_activitypub.share" shows a page: install and enable '.$packages.', or leave the option out.');

        $this->process($this->container(array_values(array_diff(self::NEEDS, $missing)), share: true));
    }

    public function testThePageIsKeptWithEverythingItNeeds(): void
    {
        $container = $this->container(self::NEEDS, share: true);
        $this->process($container);

        self::assertTrue($container->hasDefinition(ShareController::class));
    }

    public function testNothingIsAskedWithoutThePage(): void
    {
        $container = $this->container([], share: false);
        $this->process($container);

        self::assertFalse($container->hasDefinition(ShareController::class));
    }

    private function process(ContainerBuilder $container): void
    {
        new PhilActivitypubBundle()->build($container);

        foreach ($container->getCompilerPassConfig()->getBeforeOptimizationPasses() as $pass) {
            if ($pass instanceof SharePagePass) {
                $pass->process($container);

                return;
            }
        }

        self::fail('The bundle adds the pass.');
    }

    /**
     * @param list<string> $services
     */
    private function container(array $services, bool $share): ContainerBuilder
    {
        $container = new ContainerBuilder();

        foreach ([...$services, ...($share ? [ShareController::class] : [])] as $service) {
            $container->register($service, stdClass::class);
        }

        return $container;
    }
}
