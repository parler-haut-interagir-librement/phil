<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use Dom\Element;
use Dom\HTMLDocument;
use FilesystemIterator;
use Override;
use Phil\UxKitBundle\Application\Showcase\RecipeCatalog;
use Phil\UxKitBundle\Infrastructure\Showcase\ExampleRenderer;
use Phil\UxKitBundle\Infrastructure\Showcase\ShowcaseController;
use Phil\UxKitBundle\Infrastructure\Twig\RequiredRecipes;
use Phil\UxKitBundle\PhilUxKitBundle;
use Phil\UxKitBundle\Tests\Functional\App\RecordingLogger;
use Phil\UxKitBundle\Tests\Functional\App\ShowcaseKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages of the showcase, over HTTP, in an application where every recipe is installed.
 */
#[CoversClass(PhilUxKitBundle::class)]
#[CoversClass(ShowcaseController::class)]
#[CoversClass(ExampleRenderer::class)]
final class ShowcaseTest extends TestCase
{
    private const string KIT = __DIR__.'/../..';

    private static string $directory;

    private static ?ShowcaseKernel $shared = null;

    /** @var ?callable */
    private $handler;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir().'/phil-ux-kit-showcase-'.bin2hex(random_bytes(6));
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::$shared?->shutdown();
        self::$shared = null;
        new Filesystem()->remove(self::$directory);
    }

    #[Override]
    protected function setUp(): void
    {
        if (!class_exists(FrameworkBundle::class)) {
            self::markTestSkipped('FrameworkBundle is installed for development only: no kernel can boot.');
        }

        $this->handler = get_exception_handler();
    }

    #[Override]
    protected function tearDown(): void
    {
        // The first kernel of the process that starts sets a handler, which PHPUnit wants back as it was.
        if (get_exception_handler() !== $this->handler) {
            restore_exception_handler();
        }
    }

    public function testNothingIsRegisteredNorServedUntilItIsTurnedOn(): void
    {
        $kernel = new ShowcaseKernel(self::$directory.'/off', []);
        $kernel->boot();

        $response = $kernel->handle(Request::create('/components/button'));

        self::assertFalse($kernel->getContainer()->has(ShowcaseController::class));
        self::assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());

        $kernel->shutdown();
    }

    public function testTheListLeadsToEveryRecipe(): void
    {
        $page = $this->page('/components/');
        $recipes = array_keys(iterator_to_array(self::recipes()));
        sort($recipes);

        self::assertSame('The components of PHIL UX', $this->text($page, 'h1'));
        self::assertSame(\count($recipes).' components', $this->text($page, 'h1 + p'));
        self::assertSame(
            array_map(static fn (string $recipe): string => '/components/'.$recipe, $recipes),
            array_map(static fn (Element $link): string => (string) $link->getAttribute('href'), $this->all($page, 'main li a')),
        );
        self::assertSame('A button, or a link that looks like one; its colour from the shared vocabulary of variant, dressed by its element.', $this->text($page, 'a[href="/components/button"] + div'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function recipes(): iterable
    {
        foreach ((array) glob(self::KIT.'/*/manifest.json') as $manifest) {
            yield basename(\dirname((string) $manifest)) => [basename(\dirname((string) $manifest))];
        }
    }

    #[DataProvider('recipes')]
    public function testEveryRecipeHasItsPageWithNothingOpenNorPlayedNorTwice(string $recipe): void
    {
        $page = $this->page('/components/'.$recipe);

        self::assertSame([], $this->all($page, 'dialog[open], [popover][open], [data-state="open"], :not(dialog *)[autofocus]'));
        self::assertDoesNotMatchRegularExpression('/data-[a-z-]+-(?:open|autoplay|focus)-value="true"/', $page->saveHtml());
        self::assertCount(1, $this->all($page, 'main'));
        // Those of the two forms read the routes and the variables of a sign-in page.
        self::assertSame(\in_array($recipe, ['login-form', 'signup-form'], true), str_contains($page->querySelector('#example-stage')->textContent ?? '', 'This example needs something'));

        $identifiers = array_map(static fn (Element $element): string => (string) $element->getAttribute('id'), $this->all($page, '[id]'));
        self::assertSame([], array_keys(array_filter(array_count_values($identifiers), static fn (int $times): bool => $times > 1)));

        // Each label and each tab still finds its element; the example of Label is a label alone.
        foreach ('label' === $recipe ? [] : ['for', 'aria-controls', 'aria-labelledby'] as $attribute) {
            foreach ($this->all($page, '[data-slot="preview-stage"] ['.$attribute.']') as $element) {
                foreach (explode(' ', (string) $element->getAttribute($attribute)) as $identifier) {
                    self::assertContains($identifier, $identifiers, $attribute);
                }
            }
        }
    }

    public function testAPageShowsTheExampleItsVariantsItsPropsAndItsFiles(): void
    {
        $page = $this->page('/components/button');

        self::assertSame('Button', $this->text($page, 'h1'));
        self::assertSame('Component', $this->text($page, '[data-slot="badge"]'));
        self::assertSame('Save', $this->text($page, '#example-stage button.isSecondary'));
        self::assertSame('<twig:Button variant="secondary">Save</twig:Button>', $this->text($page, '#example-code'));

        $variants = array_map(static fn (Element $caption): string => (string) $caption->textContent, $this->all($page, 'figcaption'));
        self::assertSame(['variant="primary"', 'variant="secondary"', 'variant="success"'], \array_slice($variants, 0, 3));
        self::assertContains(':loading="false"', $variants);
        self::assertContains(':loading="true"', $variants);
        // The other props keep the value of the example.
        self::assertCount(1, $this->all($page, 'figure button.isSecondary[aria-busy="true"]'));
        self::assertCount(1, $this->all($page, 'figure button.isDanger'));

        self::assertSame('php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle', $this->text($page, '#installation'));
        self::assertSame(['variant', 'string', "'primary'"], array_map(static fn (Element $cell): string => trim((string) $cell->textContent), \array_slice($this->all($page, 'tbody tr:first-child > *'), 0, 3)));
        self::assertStringContainsString('{%- props', $this->text($page, '#file-1'));
        self::assertSame('templates/components/Button.html.twig', $this->text($page, 'summary code'));
        self::assertStringContainsString('## Accessibility', $this->text($page, '.isProse'));
        self::assertSame(['/components/breadcrumb', '/components/button-group'], array_map(static fn (Element $link): string => (string) $link->getAttribute('href'), $this->all($page, 'nav a[rel]')));
        self::assertSame([], $this->all($page, '#frame-frame'));
    }

    public function testTheFirstAndTheLastRecipesHaveOneNeighbour(): void
    {
        self::assertCount(1, $this->all($this->page('/components/accordion'), 'nav a[rel]'));
        self::assertCount(1, $this->all($this->page('/components/accordion'), 'nav a[rel="next"][href="/components/activity-calendar"]'));
        self::assertCount(1, $this->all($this->page('/components/video'), 'nav a[rel]'));
        self::assertCount(1, $this->all($this->page('/components/video'), 'nav a[rel="prev"][href="/components/tree"]'));
    }

    public function testAnExampleThatDoesNotRenderShowsItsCodeAndSaysWhyInTheLog(): void
    {
        $page = $this->page('/components/time');

        self::assertSame('This example needs something this site does not have: only its code is shown.', $this->text($page, '#usage-stage p'));
        self::assertStringContainsString('<twig:Time', $this->text($page, '#usage-code'));

        $records = array_values(array_filter($this->logger()->records, static fn (array $record): bool => 'time' === ($record[2]['recipe'] ?? null)));
        self::assertSame('info', $records[0][0] ?? null);
        self::assertStringContainsString('Variable "', \is_string($records[0][2]['reason'] ?? null) ? $records[0][2]['reason'] : '');
    }

    public function testAWideRecipeIsInAFrameTooAndOneThatTakesThePageInItAlone(): void
    {
        $gallery = $this->page('/components/gallery');
        self::assertCount(1, $this->all($gallery, '#example-stage [data-slot="gallery"], #example-stage .isGallery'));
        self::assertCount(1, $this->all($gallery, 'iframe[src="/components/gallery/frame"]'));
        self::assertNotSame([], $this->all($gallery, 'h3 ~ .isStack > figure'));
        self::assertNotSame([], $this->all($this->page('/components/button'), 'h3 ~ .isGrid > figure'));

        $decor = $this->page('/components/seasonal-decor');
        self::assertCount(1, $this->all($decor, 'iframe[src="/components/seasonal-decor/frame"]'));
        self::assertSame([], $this->all($decor, '[data-controller="seasonal-decor"], form, figure'));
        self::assertStringContainsString('<twig:SeasonalDecor', $this->text($decor, '#frame-code'));
        self::assertStringContainsString('seasonal_decor()', $this->text($decor, '#usage'));

        self::assertCount(1, $this->all($this->page('/components/seasonal-decor/frame'), '[data-controller="seasonal-decor"]'));
    }

    public function testTheFrameHoldsTheExampleAlone(): void
    {
        $page = $this->page('/components/gallery/frame');

        self::assertCount(1, $this->all($page, 'body > main .isGallery'));
        self::assertSame([], $this->all($page, '[data-slot="skip-link"], h1, nav'));

        // A whole page keeps its own landmarks.
        self::assertCount(1, $this->all($this->page('/components/coming-soon/frame'), 'main'));
    }

    public function testThePlaygroundRendersTheChoicesWithoutAScript(): void
    {
        $page = $this->page('/components/button/playground?props[variant]=danger&props[loading]=0&props[loading]=1&props[size]=huge&props[onclick]=x&props[as][]=a');

        self::assertCount(1, $this->all($page, '#playground-example-stage button.isDanger[aria-busy="true"]'));
        self::assertSame('<twig:Button variant="danger" :loading="true">Save</twig:Button>', $this->text($page, '#playground-example-code'));
        self::assertSame('danger', $this->all($page, 'select[name="props[variant]"] option[selected]')[0]->getAttribute('value'));
        self::assertCount(1, $this->all($page, 'input[type="checkbox"][name="props[loading]"][checked]'));
        self::assertSame('default', $this->all($page, 'select[name="props[size]"] option[selected]')[0]->getAttribute('value'));
        self::assertCount(1, $this->all($page, 'form[method="get"][action="/components/button/playground"] noscript'));
    }

    public function testTheControlsTheSceneAndTheCodeStartFromTheExample(): void
    {
        foreach (['/components/button', '/components/button/playground', '/components/button/playground?props=danger'] as $address) {
            $page = $this->page($address);

            self::assertSame('secondary', $this->all($page, 'select[name="props[variant]"] option[selected]')[0]->getAttribute('value'), $address);
            self::assertCount(1, $this->all($page, '#playground-example-stage button.isSecondary'), $address);
            self::assertSame('<twig:Button variant="secondary">Save</twig:Button>', $this->text($page, '#playground-example-code'), $address);
        }
    }

    public function testEachGroupOfRadioButtonsKeepsItsOwnChoice(): void
    {
        $page = $this->page('/components/radio-group');
        $names = array_map(static fn (Element $radio): string => (string) $radio->getAttribute('name'), $this->all($page, '[data-slot="preview-stage"] input[type="radio"][checked]:not([name$="-theme"])'));

        self::assertGreaterThan(5, \count($names));
        self::assertSame($names, array_values(array_unique($names)));
        self::assertContains('plan-playground', $names);
    }

    public function testAChoiceWritesNoTemplate(): void
    {
        $this->page('/components/toggle/playground');
        $before = $this->templates();

        foreach (['default', 'outline'] as $variant) {
            foreach (['default', 'sm', 'lg'] as $size) {
                foreach (['0', '1'] as $pressed) {
                    foreach (['0', '1'] as $disabled) {
                        $this->page('/components/toggle/playground?'.http_build_query(['props' => ['variant' => $variant, 'size' => $size, 'pressed' => $pressed, 'disabled' => $disabled]]));
                    }
                }
            }
        }

        self::assertSame($before, $this->templates());
        self::assertGreaterThan(0, $before);
    }

    public function testNothingOfTheRequestIsReadAsATemplate(): void
    {
        $html = $this->page('/components/button/playground?'.http_build_query(['props' => ['variant' => '{{ 7 * 6 }}danger', '{{ 7 * 6 }}' => 'x']]))->saveHtml();

        self::assertStringNotContainsString('42', $html);
        self::assertStringNotContainsString('7 * 6', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function missing(): iterable
    {
        yield 'a recipe' => ['/components/buttons'];
        yield 'its playground' => ['/components/buttons/playground'];
        yield 'its frame' => ['/components/buttons/frame'];
        yield 'a directory of the kit' => ['/components/src'];
        yield 'a component' => ['/components/Button'];
        yield 'the playground of a recipe without a prop to change' => ['/components/kbd/playground'];
    }

    #[DataProvider('missing')]
    public function testWhatTheKitDoesNotHaveIsNotFound(string $address): void
    {
        self::assertSame(Response::HTTP_NOT_FOUND, $this->kernel()->handle(Request::create($address))->getStatusCode());
    }

    public function testThePagesOnlyReadAndSpeakTheLanguageOfTheRequest(): void
    {
        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $this->kernel()->handle(Request::create('/components/button', 'POST'))->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->kernel()->handle(Request::create('/components/button', 'HEAD'))->getStatusCode());

        $page = $this->page('/components/button', 'fr');
        self::assertSame('Variantes', $this->text($page, 'h2:has(+ h3)'));
        self::assertSame('fr', $this->all($page, 'header [lang]')[0]->getAttribute('lang'));
        self::assertStringStartsWith('Un bouton', $this->text($page, 'header [lang]'));
        self::assertSame('en', $this->all($page, '#example-stage')[0]->getAttribute('lang'));

        self::assertSame('fr', $this->all($this->page('/components/', 'fr'), 'a[href="/components/button"] + div')[0]->getAttribute('lang'));
        self::assertSame('fr', $this->all($this->page('/components/time', 'fr'), '#usage-stage p')[0]->getAttribute('lang'));
    }

    public function testTheKitItsTranslationsAndItsNamesFollowTheConfiguration(): void
    {
        $this->acme();
        new Filesystem()->dumpFile(self::$directory.'/site/box.fr.yaml', 'id: Son identifiant.');
        $kernel = new ShowcaseKernel(self::$directory.'/own', [
            'enabled' => true,
            'directory' => self::$directory.'/acme',
            'translations_directory' => self::$directory.'/site',
            'translation_domain' => 'demo',
            'left_out_lines' => ['big-box' => ['missing()'], 'box' => ['{{ missing }}']],
        ], 'ui');
        $kernel->boot();

        $recipes = $this->service($kernel, RecipeCatalog::class);
        $examples = $this->service($kernel, ExampleRenderer::class);
        $recipe = $recipes->recipe('box', 'fr');
        self::assertNotNull($recipe);

        self::assertSame('Son identifiant.', $recipe->props[0]->description);
        self::assertSame(['missing()'], $recipes->recipe('big-box')?->leftOutLines);
        self::assertSame('<button data-copy="ui">Save</button>', trim((string) $examples->render($recipe, "<twig:Button>Save</twig:Button>\n{{ missing }}", 's')));
        self::assertNull($examples->render($recipe, '{{ other }}', 's'));

        $kernel->shutdown();
    }

    public function testTheTextsAreEscapedUntilTheFiltersOfTheOtherBundlesAreThere(): void
    {
        $this->acme();

        foreach ([false, true] as $hasFilters) {
            $kernel = new ShowcaseKernel(self::$directory.'/filters-'.(int) $hasFilters, ['enabled' => true, 'directory' => self::$directory.'/acme'], '', $hasFilters);
            $kernel->boot();
            $response = $kernel->handle(Request::create('/components/box'));
            $html = (string) $response->getContent();

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
            self::assertStringNotContainsString('<script>', $html);
            self::assertSame($hasFilters, str_contains($html, '<p data-format="markdown">## Notes'));
            self::assertSame($hasFilters, str_contains($html, '<code id="file-1" translate="no"><span class="hl-twig">'));
            self::assertSame(!$hasFilters, str_contains($html, '<code id="file-1" translate="no">&lt;script&gt;'));
            // Neither a command, for a kit that GitHub does not hold, nor a neighbour that the kit does not have.
            self::assertStringNotContainsString('ux:install', $html);
            self::assertStringContainsString('rel="prev"', $html);
            self::assertStringNotContainsString('rel="next"', $html);

            $kernel->shutdown();
        }
    }

    public function testTheRecipesOfThePagesAreAmongThoseTheApplicationInstalls(): void
    {
        $kernel = $this->kernel();
        $recipes = $this->service($kernel, RequiredRecipes::class);
        $gathered = new ReflectionProperty(RequiredRecipes::class, 'packages')->getValue($recipes);
        self::assertIsArray($gathered);

        $called = [];

        foreach ((array) glob(self::KIT.'/templates/showcase/*.html.twig') as $template) {
            preg_match_all("/phil_ux_kit\\('([A-Z][A-Za-z]+)/", (string) file_get_contents((string) $template), $matches);
            array_push($called, ...array_map(static fn (string $name): string => strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name)), $matches[1]));
        }

        $called = array_values(array_unique($called));
        self::assertNotSame([], $called);
        self::assertSame([], array_diff($called, array_keys($gathered)));
        self::assertSame(['phil/ux-kit-bundle'], $gathered['playground'] ?? null);
    }

    public function testNoPageWritesATextUnescaped(): void
    {
        foreach ((array) glob(self::KIT.'/templates/showcase/*.html.twig') as $template) {
            self::assertDoesNotMatchRegularExpression('/\|\s*raw|autoescape/', (string) file_get_contents((string) $template), (string) $template);
        }
    }

    /**
     * A kit of two recipes, `big-box` and `box`, whose texts hold HTML.
     */
    private function acme(): void
    {
        $files = new Filesystem();
        $files->dumpFile(self::$directory.'/acme/manifest.json', '{"name": "Acme UI"}');
        $files->dumpFile(self::$directory.'/acme/big-box/manifest.json', '{"type": "component", "name": "BigBox"}');
        $files->dumpFile(self::$directory.'/acme/box/manifest.json', '{"type": "component", "name": "Box", "copy-files": {"templates/": "templates/"}}');
        $files->dumpFile(self::$directory.'/acme/box/component.json', '{"summary": "A <script>x</script>", "props": [{"name": "id", "type": "string|null", "default": null, "description": "The <script>x</script>."}]}');
        $files->dumpFile(self::$directory.'/acme/box/README.md', "# Box\n\nA box.\n\n```twig {\"preview\":true}\n<b>x</b>\n```\n\n## Notes\n\n<script>x</script>\n");
        $files->dumpFile(self::$directory.'/acme/box/templates/components/Box.html.twig', '<script>x</script>');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(ShowcaseKernel $kernel, string $class): object
    {
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $service = $container->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function kernel(): ShowcaseKernel
    {
        self::$shared ??= new ShowcaseKernel(self::$directory.'/on', ['enabled' => true]);
        self::$shared->boot();

        return self::$shared;
    }

    private function logger(): RecordingLogger
    {
        $logger = $this->kernel()->getContainer()->get('logger');
        self::assertInstanceOf(RecordingLogger::class, $logger);

        return $logger;
    }

    private function page(string $address, string $language = 'en'): HTMLDocument
    {
        $response = $this->kernel()->handle(Request::create($address, server: ['HTTP_ACCEPT_LANGUAGE' => $language]));
        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $address);

        return HTMLDocument::createFromString((string) $response->getContent(), \LIBXML_NOERROR);
    }

    /**
     * @return list<Element>
     */
    private function all(HTMLDocument $page, string $selector): array
    {
        return array_values(iterator_to_array($page->querySelectorAll($selector)));
    }

    private function text(HTMLDocument $page, string $selector): string
    {
        $element = $page->querySelector($selector);
        self::assertInstanceOf(Element::class, $element, $selector);

        return trim((string) $element->textContent);
    }

    /**
     * How many templates Twig has compiled.
     */
    private function templates(): int
    {
        return iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$directory.'/on/cache/twig', FilesystemIterator::SKIP_DOTS)));
    }
}
