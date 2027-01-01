<?php

declare(strict_types=1);

namespace Phil\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Every `--phil-*` property the packages read is declared, by phil/ux-css or by the package itself. One that nobody
 * declares leaves its fallback in every scheme — a light one in a dark page too — and no error says so.
 */
#[CoversNothing]
final class DesignTokensTest extends TestCase
{
    private const string PACKAGES = __DIR__.'/../packages';

    public function testEveryTokenReadIsDeclared(): void
    {
        $tokens = self::declared((string) file_get_contents(self::PACKAGES.'/ux-css/dist/phil-ux.css'));
        self::assertContains('--phil-color-surface', $tokens);
        $unknown = [];
        $read = 0;

        foreach (self::sources() as $package => $files) {
            $known = [...$tokens, ...array_merge(...array_map(self::declared(...), array_values($files)))];

            foreach ($files as $path => $source) {
                preg_match_all('/var\(\s*(--phil-[a-z0-9-]+)/', $source, $matches);
                $read += \count($matches[1]);

                foreach (array_diff(array_unique($matches[1]), $known) as $token) {
                    $unknown[] = $package.'/'.$path.': '.$token;
                }
            }
        }

        self::assertGreaterThan(0, $read);
        self::assertSame([], $unknown);
    }

    /**
     * The stylesheets, templates and scripts of each package, without their comments.
     *
     * @return array<string, non-empty-array<string, string>>
     */
    private static function sources(): array
    {
        $finder = new Finder()->files()->in(self::PACKAGES)
            ->name(['*.css', '*.twig', '*.js'])
            ->exclude(['node_modules', 'vendor', 'var', 'tests'])
            ->notPath('#^ux-css/#')
            ->sortByName();
        $sources = [];

        foreach ($finder as $file) {
            [$package, $path] = explode('/', $file->getRelativePathname(), 2);
            $sources[$package][$path] = (string) preg_replace('~/\*.*?\*/~s', '', $file->getContents());
        }

        return $sources;
    }

    /**
     * @return list<string>
     */
    private static function declared(string $source): array
    {
        preg_match_all('/(?<![\w(-])(--phil-[a-z0-9-]+)\s*:/', $source, $matches);

        return $matches[1];
    }
}
