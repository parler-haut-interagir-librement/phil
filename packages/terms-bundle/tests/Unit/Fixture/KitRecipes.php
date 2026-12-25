<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Unit\Fixture;

use FilesystemIterator;
use Phil\TermsBundle\PhilTermsBundle;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The recipes the templates draw, copied where `ux:install` would put them: from the PHIL UX kit, in a subdirectory of
 * the components or at their root.
 */
final class KitRecipes
{
    public const string PHIL = 'ux-kit-bundle';

    private function __construct()
    {
    }

    /**
     * Copies the recipes under `$root/templates/components` and gives the directory of templates that holds them.
     *
     * @param list<string> $more the recipes another bundle of the application draws
     */
    public static function install(string $kit, string $subdirectory, string $root, array $more = []): string
    {
        $target = rtrim($root.'/templates/components/'.$subdirectory, '/');
        // The kit beside this package in the monorepo, else among the development requirements of the monorepo's root,
        // else among those of the package alone: a kit is a directory with its manifest.
        $directory = array_find(
            [__DIR__.'/../../../../'.$kit, __DIR__.'/../../../../../vendor/phil/'.$kit],
            static fn (string $candidate): bool => is_file($candidate.'/manifest.json'),
        ) ?? __DIR__.'/../../../vendor/phil/'.$kit;

        foreach ([...PhilTermsBundle::RECIPES, ...$more] as $recipe) {
            $source = $directory.'/'.$recipe.'/templates/components';

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
                \assert($file instanceof SplFileInfo);
                $copy = $target.substr($file->getPathname(), \strlen($source));

                if (!is_dir(\dirname($copy))) {
                    mkdir(\dirname($copy), recursive: true);
                }

                copy($file->getPathname(), $copy);
            }
        }

        return $root.'/templates';
    }
}
