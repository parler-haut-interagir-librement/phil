<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit\Showcase;

use Override;
use Phil\UxKitBundle\Application\Showcase\RecipeCatalog;
use Phil\UxKitBundle\Application\Showcase\RecipeFile;
use Phil\UxKitBundle\Application\Showcase\ShowcaseControl;
use Phil\UxKitBundle\Application\Showcase\ShowcaseProp;
use Phil\UxKitBundle\Application\Showcase\ShowcaseRecipe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A kit written for each test: `box`, whole, and what else the test adds.
 */
#[CoversClass(RecipeCatalog::class)]
#[CoversClass(ShowcaseRecipe::class)]
#[CoversClass(RecipeFile::class)]
final class RecipeCatalogTest extends TestCase
{
    private const string README = "# Box\n\nThe README.\n\n```twig {\"preview\":true}\n<twig:Box size=\"lg\" open>x</twig:Box><twig:Box open />\n```\n\n## Usage\n\n```twig\n<twig:Box :autoplay=\"true\" />\n```\n\n## Examples\n\n```twig {\"preview\":true}\n<twig:Box open />\n```\n";

    private const string FRENCH = "# Boîte\n\nLe README.\n\n## Utilisation\n\n```twig\n<twig:Box>Ouvrir</twig:Box>\n```\n";

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-ux-kit-showcase-'.bin2hex(random_bytes(6));
        $this->write('kit/manifest.json', '{"name": "Acme UI", "homepage": "https://github.com/acme/ui"}');
        $this->write('kit/box/manifest.json', '{"type": "component", "name": "Box", "copy-files": {"templates/": "x", "assets/box.js": "x", "assets/none.js": "x"}, "dependencies": {"recipe": ["button", 3, "card"]}}');
        $this->write('kit/box/component.json', (string) json_encode([
            'summary' => 'A box.',
            'props' => [
                ['name' => 'size', 'type' => 'string', 'default' => 'sm', 'values' => ['sm', 'lg', null, 3], 'description' => 'The size.'],
                ['name' => 'look', 'type' => "'plain'|'loud'", 'default' => 'plain', 'description' => 'The look.'],
                'odd',
                ['type' => 'string'],
                ['name' => 'columns', 'type' => 'int|null', 'default' => null, 'description' => 'The columns.'],
                ['name' => 'open', 'type' => 'bool', 'default' => false, 'description' => 'Open.'],
                ['name' => 'autoplay', 'type' => 'bool', 'default' => true, 'description' => 'Played.'],
                ['name' => 'focus', 'type' => 'bool', 'default' => false, 'description' => 'Focused.'],
                ['name' => 'id', 'type' => 'string', 'default' => null, 'required' => true, 'description' => 'The identifier.'],
                ['name' => 'label', 'type' => "'a'|string", 'default' => 'a', 'description' => 'The label.'],
            ],
            'showcase' => ['values' => ['columns' => [2, 3]], 'closed' => ['focus']],
        ]));
        $this->write('kit/box/README.md', self::README);
        $this->write('kit/box/templates/components/Box/Title.html.twig', 'title');
        $this->write('kit/box/templates/components/Box.html.twig', 'box');
        $this->write('kit/box/assets/box.js', 'export {};');
        $this->write('kit/box/assets/other.js', '');
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheRecipesOfTheKitInAlphabeticalOrder(): void
    {
        $this->write('kit/avatar/manifest.json', '{"name": "Avatar"}');
        $this->write('kit/Card/manifest.json', '{"name": "Card"}');
        $this->write('kit/doc/index.md', '');
        $this->write('kit/bad/manifest.json', '{');

        self::assertSame('Acme UI', $this->catalog()->name());
        self::assertSame(['avatar', 'bad', 'box'], $this->catalog()->slugs());
        // A manifest that does not read leaves its recipe out.
        self::assertSame(['Avatar', 'Box'], array_map(static fn (ShowcaseRecipe $recipe): string => $recipe->name, $this->catalog()->recipes()));
        self::assertSame([], new RecipeCatalog($this->directory.'/none')->slugs());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function strangers(): iterable
    {
        yield 'a path' => ['../kit/box'];
        yield 'a path below' => ['box/../box'];
        yield 'a capital' => ['Box'];
        yield 'an empty name' => [''];
        yield 'a line after' => ["box\n"];
        yield 'none of the kit' => ['button'];
    }

    #[DataProvider('strangers')]
    public function testNothingButARecipeOfTheKitIsRead(string $slug): void
    {
        $this->write("kit/box\n/manifest.json", '{"name": "Box"}');

        self::assertNull($this->catalog()->recipe($slug));
    }

    public function testARecipeIsReadWholeWithItsExamplesClosed(): void
    {
        $recipe = $this->box();

        self::assertSame(['box', 'Box', 'component', 'A box.', 'en', 'en'], [$recipe->slug, $recipe->name, $recipe->type, $recipe->description, $recipe->locale, $recipe->descriptionLocale]);
        self::assertSame(['button', 'card'], $recipe->requires);
        self::assertSame('<twig:Box size="lg" :autoplay="false">x</twig:Box><twig:Box :autoplay="false" />', $recipe->preview);
        self::assertSame('<twig:Box :autoplay="false" />', $recipe->usage);
        self::assertSame([['markdown' => '## Examples', 'preview' => '<twig:Box :autoplay="false" />']], $recipe->notes);
        self::assertFalse($recipe->isWide);
        self::assertFalse($recipe->isFramed);
        self::assertSame([], $recipe->leftOutLines);
    }

    public function testThePropsComeFromTheManifestOfTheComponent(): void
    {
        $props = array_column(array_map(static fn (ShowcaseProp $prop): array => ['name' => $prop->name, 'prop' => $prop], $this->box()->props), 'prop', 'name');

        self::assertSame(['size', 'look', 'columns', 'open', 'autoplay', 'focus', 'id', 'label'], array_keys($props));
        self::assertSame(['sm', 'lg', 3], $props['size']->values);
        self::assertSame(['plain', 'loud'], $props['look']->values);
        self::assertSame([2, 3], $props['columns']->values);
        self::assertSame([], $props['label']->values);
        self::assertSame(['open', 'autoplay', 'focus'], array_keys(array_filter($props, static fn (ShowcaseProp $prop): bool => $prop->isClosed)));
        self::assertSame(['id'], array_keys(array_filter($props, static fn (ShowcaseProp $prop): bool => $prop->isRequired)));
        self::assertSame(['string', 'The size.', 'sm', 'en'], [$props['size']->type, $props['size']->description, $props['size']->default, $props['size']->descriptionLocale]);
    }

    public function testAManifestThatIsNotOneGivesNoProp(): void
    {
        $this->write('kit/box/component.json', '{"props": "size", "showcase": "wide"}');

        self::assertSame([], $this->box()->props);
        self::assertSame('The README.', $this->box()->description);

        $this->write('kit/box/component.json', '{');

        self::assertSame([], $this->box()->props);
        self::assertSame([], $this->box()->controls());
    }

    public function testTheValuesOfTheShowcaseComeBeforeThoseOfTheProp(): void
    {
        $this->write('kit/box/component.json', '{"props": [{"name": "size", "type": "string", "values": ["sm", "md", "lg"]}, {"name": "tone", "type": "\'a\'|\'b\'|string"}], "showcase": {"values": {"size": ["sm", "lg"]}}}');

        self::assertSame(['sm', 'lg'], $this->box()->props[0]->values);
        self::assertSame([], $this->box()->props[1]->values);
    }

    public function testARecipeSaysNothingOfItsPlaceByDefault(): void
    {
        $recipe = new ShowcaseRecipe('box', 'Box', 'component', '', '<b>x</b>');
        $size = new ShowcaseProp('size', 'string', '', 'sm', values: ['sm', 'lg']);

        self::assertFalse($recipe->isWide);
        self::assertFalse($recipe->isFramed);
        // An example that does not call the component keeps its code.
        self::assertSame('<b>x</b>', $recipe->previewWith([new ShowcaseControl($size, 'lg')]));
    }

    public function testTheControlsStartFromTheExampleAndTakeWhatIsAsked(): void
    {
        $recipe = $this->box();

        self::assertSame(['size' => 'lg', 'look' => 'plain', 'columns' => null], $this->values($recipe->controls()));
        self::assertSame(['size' => 3, 'look' => 'loud', 'columns' => null], $this->values($recipe->controls(['size' => '3', 'look' => 'loud', 'columns' => '5', 'open' => '1', 'onclick' => 'x'])));
        self::assertSame(['size' => 'lg', 'look' => 'plain', 'columns' => 2], $this->values($recipe->controls(['size' => ['sm'], 'look' => 1, 'columns' => '2'])));
    }

    public function testTheCodeShownFollowsTheControls(): void
    {
        $recipe = $this->box();

        self::assertSame($recipe->preview, $recipe->previewWith($recipe->controls()));
        self::assertSame(
            '<twig:Box :autoplay="false" look="loud" :columns="2">x</twig:Box><twig:Box :autoplay="false" />',
            $recipe->previewWith($recipe->controls(['size' => 'sm', 'look' => 'loud', 'columns' => '2'])),
        );
    }

    public function testARecipeThatTakesThePageHasNoControl(): void
    {
        $this->write('kit/box/component.json', '{"props": [{"name": "loading", "type": "bool", "default": false}], "showcase": {"isWide": true}}');
        self::assertTrue($this->box()->isWide);
        self::assertCount(1, $this->box()->controls());

        $this->write('kit/box/component.json', '{"props": [{"name": "loading", "type": "bool", "default": false}], "showcase": {"isFramed": true}}');
        self::assertFalse($this->box()->isWide);
        self::assertTrue($this->box()->isFramed);
        self::assertSame([], $this->box()->controls());
    }

    public function testTheLinesToLeaveOutAreThoseOfTheRecipe(): void
    {
        $catalog = new RecipeCatalog($this->directory.'/kit', leftOutLines: ['box' => ['x'], 'card' => ['y']]);

        self::assertSame(['x'], $catalog->recipe('box')?->leftOutLines);
    }

    public function testTheReadmeOfTheKitComesBeforeThatOfTheSite(): void
    {
        $this->write('site/box.fr.md', self::FRENCH);
        $recipe = $this->box('fr_CA', 'site');
        self::assertSame(['Le README.', 'fr', 'fr', '<twig:Box :autoplay="false">Ouvrir</twig:Box>'], [$recipe->description, $recipe->locale, $recipe->descriptionLocale, $recipe->usage]);

        $this->write('kit/box/README.fr.md', "# Boîte\n\nCelui du kit.\n");
        self::assertSame('Celui du kit.', $this->box('fr', 'site')->description);

        $this->write('site/box.fr_CA.md', "# Boîte\n\nCelui d’ici.\n");
        self::assertSame(['Celui d’ici.', 'fr_CA'], [$this->box('fr_CA', 'site')->description, $this->box('fr_CA', 'site')->locale]);

        self::assertSame('A box.', $this->box('en', 'site')->description);
        self::assertSame('A box.', $this->box('de', 'site')->description);
    }

    public function testTheTableOfTheKitDescribesARecipeWithoutAReadmeInTheLanguage(): void
    {
        $this->write('kit/README.fr.md', "| [Autre](other/README.md) | composant | Autre | Fait |\n| [Box](box/README.fr.md) | composant | Une boîte `'a'\\|'b'` | Fait |\n");
        $recipe = $this->box('fr');

        self::assertSame(["Une boîte `'a'|'b'`", 'fr', 'en'], [$recipe->description, $recipe->descriptionLocale, $recipe->locale]);
        self::assertSame(['A box.', 'en'], [$this->box('de')->description, $this->box('de')->descriptionLocale]);
        self::assertSame('A box.', $this->box('en')->description);
    }

    public function testTheDescriptionsOfThePropsOfTheSite(): void
    {
        $this->write('site/box.fr.yaml', "size: La taille.\nlook: 3\n");
        $props = $this->box('fr', 'site')->props;

        self::assertSame(['La taille.', 'fr'], [$props[0]->description, $props[0]->descriptionLocale]);
        self::assertSame(['The look.', 'en'], [$props[1]->description, $props[1]->descriptionLocale]);
        self::assertSame('La taille.', $this->box('fr_CA', 'site')->props[0]->description);

        // A file that does not read leaves the English descriptions, or those of the language without the country.
        $this->write('site/box.fr_CA.yaml', "size: 'La\n");
        self::assertSame('La taille.', $this->box('fr_CA', 'site')->props[0]->description);
        $this->write('site/box.fr.yaml', 'text');
        self::assertSame('The size.', $this->box('fr', 'site')->props[0]->description);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'a path' => ['fr/secret'];
        yield 'a path after a language' => ['fr_../secret'];
        yield 'a path before' => ['../secret'];
        yield 'a line after' => ["fr\n"];
        yield 'English' => ['en'];
        yield 'English of a country' => ['en_CA'];
    }

    #[DataProvider('locales')]
    public function testALocaleThatReadsAsNoneNamesNoFile(string $locale): void
    {
        $this->write('site/box.'.$locale.'.md', "# Box\n\nElsewhere.\n");
        $this->write('site/box.en.md', "# Box\n\nElsewhere.\n");

        self::assertSame('A box.', $this->box($locale, 'site')->description);
    }

    public function testTheFilesCopiedByTheRecipe(): void
    {
        $files = array_map(static fn (RecipeFile $file): array => [$file->path, $file->language, $file->contents], $this->catalog()->files($this->box()));

        self::assertSame([
            ['assets/box.js', 'javascript', 'export {};'],
            ['templates/components/Box.html.twig', 'twig', 'box'],
            ['templates/components/Box/Title.html.twig', 'twig', 'title'],
        ], $files);

        $this->write('kit/box/manifest.json', '{"name": "Box", "copy-files": {"templates": "x"}}');
        self::assertSame('templates/components/Box.html.twig', $this->catalog()->files($this->box())[0]->path ?? null);

        $this->write('kit/box/manifest.json', '{"name": "Box", "copy-files": {"assets/box.css": "x"}}');
        $this->write('kit/box/assets/box.css', '');

        self::assertSame('css', $this->catalog()->files($this->box())[0]->language ?? null);
    }

    public function testTheCommandDownloadsTheKitFromGitHubOnly(): void
    {
        self::assertSame('php bin/console ux:install box --kit=github.com/acme/ui', $this->catalog()->command($this->box()));

        $this->write('kit/manifest.json', '{"homepage": "https://example.com/https://github.com/acme/ui"}');
        self::assertNull($this->catalog()->command($this->box()));
        self::assertSame('', $this->catalog()->name());
    }

    /**
     * @param list<ShowcaseControl> $controls
     *
     * @return array<string, string|int|bool|null>
     */
    private function values(array $controls): array
    {
        $values = [];

        foreach ($controls as $control) {
            $values[$control->prop->name] = $control->value;
        }

        return $values;
    }

    private function box(string $locale = 'en', ?string $translations = null): ShowcaseRecipe
    {
        $recipe = $this->catalog($translations)->recipe('box', $locale);
        self::assertInstanceOf(ShowcaseRecipe::class, $recipe);

        return $recipe;
    }

    private function catalog(?string $translations = null): RecipeCatalog
    {
        return new RecipeCatalog($this->directory.'/kit', null === $translations ? null : $this->directory.'/'.$translations);
    }

    private function write(string $path, string $contents): void
    {
        new Filesystem()->dumpFile($this->directory.'/'.$path, $contents);
    }
}
