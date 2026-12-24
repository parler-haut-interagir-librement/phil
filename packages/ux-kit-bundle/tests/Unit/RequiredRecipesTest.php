<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use Phil\UxKitBundle\Application\RecipeNames;
use Phil\UxKitBundle\Infrastructure\Twig\RequiredRecipes;
use Phil\UxKitBundle\Tests\Functional\App\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\UX\TwigComponent\ComponentTemplateFinder;
use Twig\Loader\ArrayLoader;

#[CoversClass(RequiredRecipes::class)]
final class RequiredRecipesTest extends TestCase
{
    private const string KIT = __DIR__.'/../..';

    private const string INSTALL = 'php bin/console ux:install %s --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle';

    public function testNothingIsSaidWhenEveryRecipeIsInstalled(): void
    {
        self::assertSame([], $this->problems(['button' => ['acme/polls'], 'label' => ['acme/polls']], ['Button', 'Label']));
    }

    public function testNothingIsSaidWhenNothingIsDeclared(): void
    {
        self::assertSame([], $this->problems([], []));
    }

    public function testEachMissingRecipeIsGivenWithItsPackagesAndItsCommand(): void
    {
        self::assertSame(
            [
                '- button, called by acme/polls, acme/faq: '.\sprintf(self::INSTALL, 'button'),
                '- label, called by acme/faq: '.\sprintf(self::INSTALL, 'label'),
            ],
            $this->problems(['button' => ['acme/polls', 'acme/faq'], 'input' => ['acme/polls'], 'label' => ['acme/faq']], ['Input']),
        );
    }

    public function testTheMissingPartsOfARecipeAreNamed(): void
    {
        self::assertSame(
            ['- avatar, called by acme/polls: without ui:Avatar:Badge, ui:Avatar:GroupCount; '.\sprintf(self::INSTALL, 'avatar')],
            $this->problems(['avatar' => ['acme/polls']], ['ui/Avatar', 'ui/Avatar/Fallback', 'ui/Avatar/Group', 'ui/Avatar/Image'], 'ui'),
        );
    }

    public function testARecipeInstalledInAnotherSubdirectoryIsMissing(): void
    {
        self::assertSame(['- button, called by acme/polls: '.\sprintf(self::INSTALL, 'button')], $this->problems(['button' => ['acme/polls']], ['ui/Button']));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknown(): iterable
    {
        yield 'a name the kit does not have' => ['buton'];
        yield 'a directory that is not a recipe' => ['src'];
        yield 'a path out of the kit' => ['../ux-kit-bundle/button'];
        yield 'a path within the kit' => ['button/../button'];
        yield 'a line after the name' => ["button\n"];
        yield 'nothing' => [''];
    }

    #[DataProvider('unknown')]
    public function testARecipeTheKitDoesNotHaveIsUnknownWithoutACommand(string $recipe): void
    {
        self::assertSame(
            explode("\n", '- '.$recipe.', called by acme/polls: unknown to this version of the kit'),
            $this->problems([$recipe => ['acme/polls']], ['Button']),
        );
    }

    public function testNothingIsCheckedWithoutTwigComponent(): void
    {
        $logger = new RecordingLogger();

        self::assertSame([], new RequiredRecipes(['button' => ['acme/polls']], self::KIT, new RecipeNames(), null, $logger)->warmUp(''));
        self::assertSame([], $logger->records);
    }

    public function testNoLoggerIsNeeded(): void
    {
        self::assertSame([], new RequiredRecipes(['button' => ['acme/polls']], self::KIT, new RecipeNames(), new ComponentTemplateFinder(new ArrayLoader(), 'components'))->warmUp(''));
    }

    public function testItRunsEachTimeTheContainerIsBuilt(): void
    {
        self::assertFalse(new RequiredRecipes([], self::KIT, new RecipeNames())->isOptional());
    }

    /**
     * @param array<string, list<string>> $packages
     * @param list<string>                $installed the templates of the components directory
     *
     * @return list<string> the lines of the one warning, a recipe each
     */
    private function problems(array $packages, array $installed, string $subdirectory = ''): array
    {
        $templates = [];

        foreach ($installed as $component) {
            $templates['components/'.$component.'.html.twig'] = '';
        }

        $logger = new RecordingLogger();
        self::assertSame([], new RequiredRecipes($packages, self::KIT, new RecipeNames($subdirectory), new ComponentTemplateFinder(new ArrayLoader($templates), 'components'), $logger)->warmUp(''));

        if ([] === $logger->records) {
            return [];
        }

        self::assertCount(1, $logger->records);
        [$level, $message, $context] = $logger->records[0];
        self::assertSame('warning', $level);
        self::assertSame("Recipes of the UX kit are missing from the application; the pages that call them fail.\n{recipes}\nWhen they are installed in a subdirectory, phil_ux_kit.components.subdirectory names it where the UX Toolkit is not installed.", $message);
        self::assertIsString($context['recipes'] ?? null);

        return explode("\n", $context['recipes']);
    }
}
