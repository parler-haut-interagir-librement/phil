<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The `component.json` of a recipe, the manifest of its component the grid of 2026-12-19 asks for, beside the
 * `manifest.json` the Toolkit reads: the source of its documentation and, at lot I, of the types of its web component.
 * It is checked against what the recipe really is, so that it cannot drift: its props in the order of the template, its
 * classes in phil-ux, its controller and core copied, its messages in both catalogs of the bundle.
 */
#[CoversNothing]
final class ComponentManifestTest extends TestCase
{
    private const string KIT = __DIR__.'/../..';

    private const array SECTIONS = ['name', 'summary', 'lot', 'element', 'classes', 'pattern', 'props', 'variants', 'a11y', 'states', 'edgeCases', 'tests'];

    private const array LOCALES = ['en', 'fr'];

    /** The recipes still to be given their manifest: a name leaves the list with its file. */
    private const array WITHOUT_MANIFEST = [
        'activity-calendar',
        'alert-dialog',
        'animated-button',
        'animated-headline',
        'aspect-ratio',
        'autosave-status',
        'avatar',
        'badge',
        'before-after',
        'breadcrumb',
        'button-group',
        'card',
        'carousel',
        'celebration',
        'chart',
        'checkbox',
        'collapsible',
        'color-picker',
        'coming-soon',
        'copy-button',
        'date-picker',
        'dialog',
        'dropdown-menu',
        'empty',
        'error-summary',
        'field',
        'figure',
        'file-input',
        'gallery',
        'hero',
        'hotspots',
        'illustration',
        'image',
        'input',
        'item',
        'kbd',
        'label',
        'lightbox',
        'login-form',
        'logo',
        'number-input',
        'podium',
        'popover',
        'progress',
        'progress-ring',
        'qr-code',
        'radio-group',
        'rating',
        'reaction-button',
        'reaction-picker',
        'scratch-card',
        'scroll-area',
        'seasonal-decor',
        'separator',
        'sheet',
        'signup-form',
        'skeleton',
        'skip-link',
        'sparkline',
        'spinner',
        'stepper',
        'sticky-header',
        'switch',
        'table',
        'tabs',
        'tag',
        'textarea',
        'theme-switcher',
        'timeline',
        'toggle',
        'toggle-group',
        'tooltip',
        'tree',
        'video',
    ];

    /**
     * @return iterable<string, array{string}>
     */
    public static function manifests(): iterable
    {
        $paths = glob(self::KIT.'/*/component.json');
        self::assertIsArray($paths);

        foreach ($paths as $path) {
            yield basename(\dirname($path)) => [\dirname($path)];
        }
    }

    public function testEveryRecipeHasItsManifest(): void
    {
        $paths = glob(self::KIT.'/*/manifest.json');
        self::assertIsArray($paths);
        $without = array_filter(array_map(static fn (string $path): string => basename(\dirname($path)), $paths), static fn (string $recipe): bool => !is_file(self::KIT.'/'.$recipe.'/component.json'));

        self::assertEqualsCanonicalizing(self::WITHOUT_MANIFEST, array_values($without));
    }

    #[DataProvider('manifests')]
    public function testItHasEverySection(string $recipe): void
    {
        $manifest = $this->manifest($recipe);

        foreach (self::SECTIONS as $section) {
            self::assertArrayHasKey($section, $manifest, $section);
        }

        self::assertSame($this->json($recipe.'/manifest.json')['name'] ?? null, $manifest['name']);
        self::assertIsArray($manifest['tests']);
        self::assertArrayHasKey('automated', $manifest['tests']);
        self::assertArrayHasKey('manual', $manifest['tests']);
        self::assertArrayHasKey('knownIssues', $manifest['tests']);
    }

    #[DataProvider('manifests')]
    public function testItsPropsAreThoseOfTheTemplateInTheirOrder(string $recipe): void
    {
        $manifest = $this->manifest($recipe);
        $template = (string) file_get_contents(\sprintf('%s/templates/components/%s.html.twig', $recipe, $this->string($manifest['name'])));
        // A template without props declares none.
        preg_match('/\{%-? props(.*?)-?%\}/s', $template, $block);
        preg_match_all('/^\s*([a-z][A-Za-z]*)(?: = (.+?))?,?$/m', $block[1] ?? '', $props);

        self::assertIsArray($manifest['props']);
        $names = array_map(fn (mixed $prop): string => $this->string(\is_array($prop) ? ($prop['name'] ?? null) : null), $manifest['props']);
        self::assertSame($props[1], $names);

        self::assertIsArray($manifest['variants']);

        foreach ($manifest['variants'] as $variant) {
            self::assertIsArray($variant);
            self::assertContains($variant['prop'] ?? null, $names);
        }
    }

    #[DataProvider('manifests')]
    public function testItsControllerAndItsCoreAreCopiedByTheRecipe(string $recipe): void
    {
        $controller = $this->manifest($recipe)['controller'] ?? null;

        if (null === $controller) {
            // A recipe without a script: the manifest says so, and has nothing to copy.
            self::assertArrayHasKey('controller', $this->manifest($recipe));

            return;
        }

        self::assertIsArray($controller);
        $source = $recipe;

        // `recipe`: the controller is that of another recipe, installed with this one.
        if (null !== $other = $controller['recipe'] ?? null) {
            $dependencies = $this->json($recipe.'/manifest.json')['dependencies'] ?? null;
            self::assertIsArray($dependencies);
            self::assertContains($other, (array) ($dependencies['recipe'] ?? []));
            $source = self::KIT.'/'.$this->string($other);
        }

        foreach ($this->identifiers($controller) as $identifier) {
            self::assertFileExists(\sprintf('%s/assets/controllers/%s_controller.js', $source, str_replace('-', '_', $identifier)));
        }

        foreach ([$controller['core'] ?? null, ...(array) ($controller['modules'] ?? [])] as $module) {
            self::assertFileExists($source.'/assets/controllers/'.$this->string($module));
        }
    }

    #[DataProvider('manifests')]
    public function testEveryControllerOfTheTemplatesIsDeclared(string $recipe): void
    {
        $controller = $this->manifest($recipe)['controller'] ?? null;
        $declared = \is_array($controller) ? $this->identifiers($controller) : [];

        preg_match_all('/data-controller="([^"{]+)"|\'data-controller\': \'([^\']+)\'/', $this->templates($recipe), $matches);
        $named = array_filter(explode(' ', implode(' ', [...$matches[1], ...$matches[2]])), static fn (string $identifier): bool => '' !== $identifier);

        self::assertSame([], array_values(array_diff($named, $declared)));
    }

    #[DataProvider('manifests')]
    public function testEveryMessageOfTheTemplatesIsDeclared(string $recipe): void
    {
        $translations = $this->manifest($recipe)['translations'] ?? null;
        $declared = \is_array($translations) ? (array) ($translations['keys'] ?? []) : [];

        self::assertEqualsCanonicalizing($this->messages($this->templates($recipe)), $declared);
    }

    #[DataProvider('manifests')]
    public function testItsMessagesAreInBothCatalogs(string $recipe): void
    {
        $translations = $this->manifest($recipe)['translations'] ?? null;

        if (null === $translations) {
            // A recipe without a text of its own: the manifest says so.
            self::assertArrayHasKey('translations', $this->manifest($recipe));

            return;
        }

        self::assertIsArray($translations);
        self::assertSame('phil_ux_kit', $translations['domain'] ?? null);
        self::assertIsArray($translations['keys'] ?? null);

        foreach (self::LOCALES as $locale) {
            $catalog = require self::KIT.'/translations/phil_ux_kit+intl-icu.'.$locale.'.php';
            self::assertIsArray($catalog);

            foreach ($translations['keys'] as $key) {
                self::assertIsString($key);
                self::assertArrayHasKey($key, $catalog, $locale);
            }
        }
    }

    public function testBothCatalogsHoldTheSameMessages(): void
    {
        $keys = array_map(static fn (string $locale): array => array_keys((array) require self::KIT.'/translations/phil_ux_kit+intl-icu.'.$locale.'.php'), self::LOCALES);

        self::assertSame($keys[0], $keys[1]);
    }

    public function testTheTemplatesAndTheCatalogsHoldTheSameMessages(): void
    {
        $templates = [...(array) glob(self::KIT.'/*/templates/components/*.html.twig'), ...(array) glob(self::KIT.'/*/templates/components/*/*.html.twig')];
        self::assertContainsOnlyString($templates);
        $used = [];

        foreach ($templates as $template) {
            $messages = $this->messages((string) file_get_contents($template));

            if ([] === $messages) {
                continue;
            }

            array_push($used, ...$messages);
            $recipe = \dirname($template, 'components' === basename(\dirname($template)) ? 3 : 4);
            $dependencies = $this->json($recipe.'/manifest.json')['dependencies'] ?? null;
            self::assertIsArray($dependencies);
            self::assertContains('symfony/translation:^8.2', (array) ($dependencies['composer'] ?? []), $recipe.' installs the translator its template calls');
        }

        // The filter `value_change` writes a word of its own.
        preg_match_all("/->trans\\('([^']+)', \\[\\], 'phil_ux_kit'/", (string) file_get_contents(self::KIT.'/src/Infrastructure/Twig/TextExtension.php'), $filters);
        array_push($used, ...$filters[1]);

        self::assertEqualsCanonicalizing($this->catalog(), array_values(array_unique($used)));
    }

    #[DataProvider('manifests')]
    public function testItsClassesAreThoseOfTheStylesheet(string $recipe): void
    {
        $sheet = self::KIT.'/../ux-css/dist/phil-ux.css';

        if (!is_file($sheet)) {
            self::markTestSkipped('phil/ux-css is not next to this kit.');
        }

        $css = (string) file_get_contents($sheet);
        self::assertIsArray($this->manifest($recipe)['classes']);

        foreach ($this->manifest($recipe)['classes'] as $class) {
            self::assertMatchesRegularExpression('/\.'.$this->string($class).'\b/', $css);
        }
    }

    /**
     * @param array<array-key, mixed> $controller
     *
     * @return list<string> the identifier of the controller, then those of the `others` its recipe brings
     */
    private function identifiers(array $controller): array
    {
        $others = array_map(static fn (mixed $other): mixed => \is_array($other) ? ($other['identifier'] ?? null) : null, array_values((array) ($controller['others'] ?? [])));

        return array_map($this->string(...), [$controller['identifier'] ?? null, ...$others]);
    }

    private function templates(string $recipe): string
    {
        $templates = [...(array) glob($recipe.'/templates/components/*.html.twig'), ...(array) glob($recipe.'/templates/components/*/*.html.twig')];
        self::assertContainsOnlyString($templates);

        return implode('', array_map(file_get_contents(...), $templates));
    }

    /**
     * @return list<string>
     */
    private function messages(string $source): array
    {
        preg_match_all("/'([^']+)'\\|trans\\(/", $source, $matches);
        // `('image.creation.' ~ _code)|trans`: one message for each code of the list the template keeps.
        preg_match_all("/\\('([^']+\\.)' ~ \\w+\\)\\|trans\\(/", $source, $families);
        $family = array_filter($this->catalog(), static fn (string $message): bool => array_any($families[1], static fn (string $prefix): bool => str_starts_with($message, $prefix) && str_contains($source, "'".substr($message, \strlen($prefix))."'")));

        return array_values(array_unique([...$matches[1], ...$family]));
    }

    /**
     * @return list<string>
     */
    private function catalog(): array
    {
        $messages = array_keys((array) require self::KIT.'/translations/phil_ux_kit+intl-icu.en.php');
        self::assertContainsOnlyString($messages);

        return $messages;
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(string $recipe): array
    {
        return $this->json($recipe.'/component.json');
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $path): array
    {
        $json = json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($json);

        /** @var array<string, mixed> $json */
        return $json;
    }

    private function string(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }
}
