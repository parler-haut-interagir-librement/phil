<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use Override;
use Phil\UxKitBundle\Infrastructure\DependencyInjection\RequiredRecipesPass;
use Phil\UxKitBundle\Infrastructure\Twig\RequiredRecipes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(RequiredRecipesPass::class)]
final class RequiredRecipesPassTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = realpath(sys_get_temp_dir()).'/phil-ux-kit-recipes-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheRecipesOfTheBundlesAreGatheredByName(): void
    {
        $this->package('polls', '{"name": "acme/polls", "extra": {"phil-ux-kit": {"recipes": ["field", "button"]}}}');
        $this->package('faq', '{"name": "acme/faq", "extra": {"phil-ux-kit": {"recipes": ["button", "button"]}}}');

        self::assertSame(
            ['button' => ['acme/polls', 'acme/faq'], 'field' => ['acme/polls']],
            $this->gathered(['Polls' => ['path' => $this->directory.'/polls'], 'Faq' => ['path' => $this->directory.'/faq']]),
        );
    }

    public function testABundleWhoseClassIsInSrcIsReadAtTheRootOfItsPackage(): void
    {
        $this->package('polls', '{"name": "acme/polls", "extra": {"phil-ux-kit": {"recipes": ["button"]}}}');
        mkdir($this->directory.'/polls/src');

        self::assertSame(['button' => ['acme/polls']], $this->gathered(['Polls' => ['path' => $this->directory.'/polls/src']]));
    }

    public function testAPackageWithoutANameIsNamedAfterItsBundle(): void
    {
        $this->package('polls', '{"extra": {"phil-ux-kit": {"recipes": ["button"]}}}');

        self::assertSame(['button' => ['Polls']], $this->gathered(['Polls' => ['path' => $this->directory.'/polls']]));
    }

    public function testAnotherBundleIsReadAfterOneWithoutAComposerFile(): void
    {
        $this->package('polls', '{"name": "acme/polls", "extra": {"phil-ux-kit": {"recipes": [3, "button"]}}}');

        self::assertSame(
            ['button' => ['acme/polls']],
            $this->gathered(['None' => ['path' => $this->directory.'/none/src'], 'Odd' => 'odd', 'Pathless' => [], 'Polls' => ['path' => $this->directory.'/polls']]),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filesWithoutRecipes(): iterable
    {
        yield 'invalid JSON' => ['{'];
        yield 'not an object' => ['"text"'];
        yield 'no extra' => ['{"name": "acme/polls"}'];
        yield 'an extra that is a text' => ['{"extra": "text"}'];
        yield 'nothing for the kit' => ['{"extra": {"branch-alias": {}}}'];
        yield 'a kit that is a text' => ['{"extra": {"phil-ux-kit": "button"}}'];
        yield 'recipes that are a text' => ['{"extra": {"phil-ux-kit": {"recipes": "button"}}}'];
    }

    #[DataProvider('filesWithoutRecipes')]
    public function testAFileThatDeclaresNoneGivesNone(string $json): void
    {
        $this->package('polls', $json);

        self::assertSame([], $this->gathered(['Polls' => ['path' => $this->directory.'/polls']]));
    }

    public function testTheContainerFollowsTheComposerFilesItRead(): void
    {
        $this->package('polls', '{}');
        $container = $this->container(['Polls' => ['path' => $this->directory.'/polls']]);

        new RequiredRecipesPass()->process($container);

        self::assertEquals([new FileResource($this->directory.'/polls/composer.json')], $container->getResources());
    }

    public function testNothingIsReadWhenTheCheckIsOff(): void
    {
        $this->package('polls', '{}');
        $container = $this->container(['Polls' => ['path' => $this->directory.'/polls']]);
        $container->removeDefinition(RequiredRecipes::class);

        new RequiredRecipesPass()->process($container);

        self::assertSame([], $container->getResources());
    }

    public function testAContainerWithoutBundlesGivesNone(): void
    {
        self::assertSame([], $this->gathered(null));
        self::assertSame([], $this->gathered('odd'));
    }

    public function testTheRecipesOfTheKitItselfAreKept(): void
    {
        $this->package('polls', '{"name": "acme/polls", "extra": {"phil-ux-kit": {"recipes": ["button"]}}}');
        $this->package('kit', '{"name": "phil/ux-kit-bundle", "extra": {"phil-ux-kit": {"recipes": ["preview"]}}}');
        $container = $this->container(['Polls' => ['path' => $this->directory.'/polls'], 'Kit' => ['path' => $this->directory.'/kit']]);
        $container->getDefinition(RequiredRecipes::class)->setArguments([['button' => ['phil/ux-kit-bundle'], 'preview' => ['phil/ux-kit-bundle']]]);

        new RequiredRecipesPass()->process($container);

        self::assertSame(
            ['button' => ['phil/ux-kit-bundle', 'acme/polls'], 'preview' => ['phil/ux-kit-bundle']],
            $container->getDefinition(RequiredRecipes::class)->getArgument(0),
        );
    }

    private function package(string $name, string $composer): void
    {
        mkdir($this->directory.'/'.$name);
        file_put_contents($this->directory.'/'.$name.'/composer.json', $composer);
    }

    /**
     * @param array<string, array<string, string>|string>|string|null $bundles
     */
    private function gathered(array|string|null $bundles): mixed
    {
        $container = $this->container($bundles);
        new RequiredRecipesPass()->process($container);

        return $container->getDefinition(RequiredRecipes::class)->getArgument(0);
    }

    /**
     * @param array<string, array<string, string>|string>|string|null $bundles
     */
    private function container(array|string|null $bundles): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(RequiredRecipes::class)->setArguments([[]]);

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles_metadata', $bundles);
        }

        return $container;
    }
}
