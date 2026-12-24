<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application\Showcase;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The recipes of a kit, read from its directory: `manifest.json`, `component.json` and the README of each.
 *
 * In another language than English, the texts come, in this order, from the `README.<language>.md` of the recipe, from
 * the `<recipe>.<language>.md` of the translations of the site, and, for the description alone, from the table of the
 * `README.<language>.md` of the kit; those of the props, from `<recipe>.<language>.yaml`, a map of their names.
 */
final readonly class RecipeCatalog
{
    /** What would open a window or play an animation as the page loads. */
    private const array CLOSED = ['open', 'autoplay'];

    private const string GITHUB = 'https://github.com/';

    /**
     * @param array<string, list<string>> $leftOutLines the lines of the examples the site cannot render, by recipe
     */
    public function __construct(
        private string $directory,
        private ?string $translations = null,
        private array $leftOutLines = [],
    ) {
    }

    /**
     * The name of the kit.
     */
    public function name(): string
    {
        return $this->text($this->json('manifest.json')['name'] ?? null);
    }

    /**
     * The command that installs a recipe, null for a kit `ux:install` cannot download, which is not on GitHub.
     */
    public function command(ShowcaseRecipe $recipe): ?string
    {
        $homepage = $this->text($this->json('manifest.json')['homepage'] ?? null);

        return str_starts_with($homepage, self::GITHUB)
            ? \sprintf('php bin/console ux:install %s --kit=github.com/%s', $recipe->slug, substr($homepage, \strlen(self::GITHUB)))
            : null;
    }

    /**
     * @return list<string> the directories of the recipes, in alphabetical order
     */
    public function slugs(): array
    {
        return array_values(array_filter(is_dir($this->directory) ? (array) scandir($this->directory) : [], fn (mixed $slug): bool => \is_string($slug) && $this->has($slug)));
    }

    /**
     * @return list<ShowcaseRecipe>
     */
    public function recipes(string $locale = 'en'): array
    {
        return array_values(array_filter(array_map(fn (string $slug): ?ShowcaseRecipe => $this->recipe($slug, $locale), $this->slugs())));
    }

    /**
     * A recipe, or null when the kit has none of this name or its manifest does not read.
     */
    public function recipe(string $slug, string $locale = 'en'): ?ShowcaseRecipe
    {
        $manifest = $this->has($slug) ? $this->json($slug.'/manifest.json') : [];
        $name = $this->text($manifest['name'] ?? null);

        if ('' === $name) {
            return null;
        }

        $component = $this->json($slug.'/component.json');
        $showcase = $this->map($component['showcase'] ?? null);
        [$readme, $readmeLocale] = $this->readme($slug, $locale);
        [$description, $descriptionLocale] = $this->description($slug, $locale, $readme, $readmeLocale, $this->text($component['summary'] ?? null));
        $props = $this->props($component['props'] ?? null, $showcase, ...$this->propDescriptions($slug, $locale));
        $closed = [];

        foreach ($props as $prop) {
            if ($prop->isClosed) {
                $closed[$prop->name] = true === $prop->default ? new ShowcaseControl($prop, false)->attribute() : '';
            }
        }

        $close = static fn (string $code): string => new ExampleCode($code, $name)->with($closed, -1)->code;

        return new ShowcaseRecipe(
            slug: $slug,
            name: $name,
            type: $this->text($manifest['type'] ?? null),
            description: $description,
            preview: $close($readme->preview()),
            usage: $close($readme->usage()),
            locale: $readmeLocale,
            descriptionLocale: $descriptionLocale,
            notes: array_map(static fn (array $note): array => ['markdown' => $note['markdown'], 'preview' => $close($note['preview'])], $readme->notes()),
            requires: $this->texts($this->map($manifest['dependencies'] ?? null)['recipe'] ?? null),
            props: $props,
            isWide: true === ($showcase['isWide'] ?? null),
            isFramed: true === ($showcase['isFramed'] ?? null),
            leftOutLines: $this->leftOutLines[$slug] ?? [],
        );
    }

    /**
     * @return list<RecipeFile> what the recipe copies into the application
     */
    public function files(ShowcaseRecipe $recipe): array
    {
        $files = [];

        foreach (array_keys($this->map($this->json($recipe->slug.'/manifest.json')['copy-files'] ?? null)) as $source) {
            foreach ($this->paths($recipe->slug.'/'.$source) as $path) {
                $files[$path] = new RecipeFile(
                    substr($path, \strlen($recipe->slug) + 1),
                    ['js' => 'javascript', 'css' => 'css'][pathinfo($path, \PATHINFO_EXTENSION)] ?? 'twig',
                    $this->read($path),
                );
            }
        }

        ksort($files);

        return array_values($files);
    }

    /**
     * Whether the kit has this recipe; the pattern is what keeps an address inside its directory.
     */
    private function has(string $slug): bool
    {
        return 1 === preg_match('/^[a-z0-9][a-z0-9-]*$/D', $slug) && is_file($this->directory.'/'.$slug.'/manifest.json');
    }

    /**
     * @return array{RecipeReadme, string} the README of a recipe and its language
     */
    private function readme(string $slug, string $locale): array
    {
        foreach ($this->languages($locale) as $language) {
            $readme = $this->read(\sprintf('%s/README.%s.md', $slug, $language));
            $readme = '' === $readme ? $this->translation($slug, $language, 'md') : $readme;

            if ('' !== $readme) {
                return [new RecipeReadme($readme), $language];
            }
        }

        return [new RecipeReadme($this->read($slug.'/README.md')), 'en'];
    }

    /**
     * @return array{string, string} the description of a recipe and its language
     */
    private function description(string $slug, string $locale, RecipeReadme $readme, string $readmeLocale, string $summary): array
    {
        if ('en' !== $readmeLocale) {
            return [$readme->description(), $readmeLocale];
        }

        foreach ($this->languages($locale) as $language) {
            // The third column of the row that links to the README of the recipe; a bar inside a code is not a border.
            $row = '/^\| \[[^\]]+\]\('.$slug.'\/README[\w.]*\) \|[^|]*\| ((?:[^|`]|`[^`]*`)+?) \|/m';

            if (1 === preg_match($row, $this->read(\sprintf('README.%s.md', $language)), $cells)) {
                return [str_replace('\|', '|', $cells[1]), $language];
            }
        }

        return ['' === $summary ? $readme->description() : $summary, 'en'];
    }

    /**
     * @return array{array<array-key, mixed>, string} the descriptions of the props by name, and their language
     */
    private function propDescriptions(string $slug, string $locale): array
    {
        foreach ($this->languages($locale) as $language) {
            $yaml = $this->translation($slug, $language, 'yaml');

            if ('' === $yaml) {
                continue;
            }

            try {
                return [$this->map(Yaml::parse($yaml)), $language];
            } catch (ParseException) {
                // The page shows the English ones.
            }
        }

        return [[], 'en'];
    }

    /**
     * @param array<array-key, mixed> $showcase     its section of the manifest: the `values` of the props whose type lists none, and
     *                                              the props `closed` besides those of every recipe
     * @param array<array-key, mixed> $descriptions
     *
     * @return list<ShowcaseProp>
     */
    private function props(mixed $declared, array $showcase, array $descriptions, string $language): array
    {
        $values = $this->map($showcase['values'] ?? null);
        $closed = [...self::CLOSED, ...$this->texts($showcase['closed'] ?? null)];
        $props = [];

        foreach ($this->map($declared) as $prop) {
            $prop = $this->map($prop);
            $name = $this->text($prop['name'] ?? null);

            if ('' === $name) {
                continue;
            }

            $type = $this->text($prop['type'] ?? null);
            $translated = $this->text($descriptions[$name] ?? null);
            $props[] = new ShowcaseProp(
                name: $name,
                type: $type,
                description: '' === $translated ? $this->text($prop['description'] ?? null) : $translated,
                default: $prop['default'] ?? null,
                isRequired: true === ($prop['required'] ?? null),
                values: $this->values($values[$name] ?? $prop['values'] ?? null, $type),
                isClosed: \in_array($name, $closed, true),
                descriptionLocale: '' === $translated ? 'en' : $language,
            );
        }

        return $props;
    }

    /**
     * @return list<string|int> the values given, or those of a type that lists them, `'a'|'b'`
     */
    private function values(mixed $values, string $type): array
    {
        if (\is_array($values)) {
            return array_values(array_filter($values, static fn (mixed $value): bool => \is_string($value) || \is_int($value)));
        }

        return 1 === preg_match("/^'[^']*'(?:\|'[^']*')+$/D", $type) ? explode("'|'", substr($type, 1, -1)) : [];
    }

    /**
     * The languages to look for, `fr_CA` then `fr`; none for English, that of the kit. The locale of a request may come
     * from its address: only what reads as one names a file.
     *
     * @return list<string>
     */
    private function languages(string $locale): array
    {
        if (1 !== preg_match('/^([a-z]{2,3})(?:[_-][A-Za-z0-9]+)*$/D', $locale, $match) || 'en' === $match[1]) {
            return [];
        }

        return array_values(array_unique([$locale, $match[1]]));
    }

    private function translation(string $slug, string $language, string $extension): string
    {
        return null === $this->translations ? '' : $this->contents(\sprintf('%s/%s.%s.%s', $this->translations, $slug, $language, $extension));
    }

    /**
     * @return list<string> the files of a source of `copy-files`, a file or a directory
     */
    private function paths(string $source): array
    {
        $source = rtrim($source, '/');
        $path = $this->directory.'/'.$source;

        if (!is_dir($path)) {
            return is_file($path) ? [$source] : [];
        }

        $paths = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            $paths[] = $source.substr($file->getPathname(), \strlen($path));
        }

        return $paths;
    }

    private function read(string $path): string
    {
        return $this->contents($this->directory.'/'.$path);
    }

    private function contents(string $file): string
    {
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(string $path): array
    {
        return $this->map(json_decode($this->read($path), true));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    private function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    private function texts(mixed $value): array
    {
        return array_values(array_filter($this->map($value), is_string(...)));
    }
}
