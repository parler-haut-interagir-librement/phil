<?php

declare(strict_types=1);

namespace Phil\Tests;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * A bundle that draws with the UX kit requires it, names its components with `phil_ux_kit()` and declares the recipes
 * its templates call, no more: the kit warns an application of those it has not installed from that list alone.
 */
#[CoversNothing]
final class KitRecipesTest extends TestCase
{
    private const string PACKAGES = __DIR__.'/../packages';

    /**
     * What a bundle held of its own before `phil_ux_kit()`: the resolver, its option and its Twig function.
     */
    private const string OWN_RESOLVER = '{KitSubdirectory|KitComponents|kit_subdirectory|\bthis\.kit\(|(?<!phil_ux)_kit\(}';

    /**
     * The bundles that still name the recipes with a resolver of their own; a bundle leaves the list when it takes that
     * of the kit, and the list goes with the last one.
     */
    private const array TO_MOVE = [
        'accessibility-statement-bundle',
        'audio-bundle',
        'calendar-bundle',
        'comments-bundle',
        'conversation-bundle',
        'courses-bundle',
        'email-templates-bundle',
        'faq-bundle',
        'helpdesk-bundle',
        'identity-provider-bundle',
        'incident-mode-bundle',
        'legal-notices-bundle',
        'library-bundle',
        'lti-bundle',
        'moderation-bundle',
        'organizations-bundle',
        'poll-bundle',
        'reviews-bundle',
        'scheduling-poll-bundle',
        'sites-console-bundle',
        'slides-bundle',
        'terms-bundle',
        'video-bundle',
    ];

    /**
     * @return iterable<string, array{string}>
     */
    public static function bundles(): iterable
    {
        $templates = glob(self::PACKAGES.'/*/templates', \GLOB_ONLYDIR);

        foreach (false === $templates ? [] : $templates as $directory) {
            $package = basename(\dirname($directory));

            if ('ux-kit-bundle' !== $package) {
                yield $package => [$package];
            }
        }
    }

    #[DataProvider('bundles')]
    public function testABundleDeclaresTheRecipesItsTemplatesCall(string $package): void
    {
        $source = $this->source($package.'/templates');
        preg_match_all('/\bphil_ux_kit\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $source, $calls);
        preg_match_all('/\bphil_ux_kit\((?!\))/', $source, $all);
        self::assertSameSize($all[0], $calls[1], 'A name that is computed cannot be checked: write it whole.');
        // The layout of the kit calls `SkipLink` for the page that extends it.
        $called = str_contains($source, "{% extends '@PhilUxKit/layout.html.twig' %}") ? [...$calls[1], 'SkipLink'] : $calls[1];
        $recipes = array_values(array_unique(array_map($this->recipe(...), $called)));
        sort($recipes);

        $composer = json_decode((string) file_get_contents(self::PACKAGES.'/'.$package.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        $extra = \is_array($composer['extra'] ?? null) ? $composer['extra'] : [];
        $kit = \is_array($extra['phil-ux-kit'] ?? null) ? $extra['phil-ux-kit'] : [];
        self::assertSame($recipes, $kit['recipes'] ?? []);

        if ([] !== $recipes) {
            self::assertIsArray($composer['require'] ?? null);
            self::assertArrayHasKey('phil/ux-kit-bundle', $composer['require']);
        }
    }

    #[DataProvider('bundles')]
    public function testABundleHoldsNoResolverOfItsOwn(string $package): void
    {
        $holds = 1 === preg_match(self::OWN_RESOLVER, $this->source($package.'/src').$this->source($package.'/templates'));

        self::assertSame(\in_array($package, self::TO_MOVE, true), $holds, $holds ? 'phil_ux_kit() names the recipes.' : 'Take the bundle out of TO_MOVE.');
    }

    /**
     * The recipe a component comes with, found among its files: `Field:Label` comes with `field`.
     */
    private function recipe(string $component): string
    {
        $files = glob(self::PACKAGES.'/ux-kit-bundle/*/templates/components/'.str_replace(':', '/', $component).'.html.twig');
        self::assertIsArray($files);
        self::assertCount(1, $files, 'The component '.$component.' of one recipe of the kit.');

        return basename(\dirname($files[0], 3 + substr_count($component, ':')));
    }

    private function source(string $directory): string
    {
        $source = '';

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::PACKAGES.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (\in_array($file->getExtension(), ['php', 'twig'], true)) {
                $source .= file_get_contents($file->getPathname());
            }
        }

        return $source;
    }
}
