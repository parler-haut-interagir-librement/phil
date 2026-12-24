<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Twig\Environment;
use Twig\Source;

/**
 * Every template of every recipe, and the page the bundles extend, compile without a deprecation of Twig: those of
 * today are the syntax errors of its next major version, as the "??" written without parentheses next to another
 * operator, whose precedence changes.
 */
#[CoversNothing]
final class TemplateDeprecationsTest extends KitTestCase
{
    public function testNoTemplateTriggersADeprecationOfTwig(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $recipes = glob(\dirname(__DIR__, 2).'/*/templates', \GLOB_ONLYDIR);
        self::assertIsArray($recipes);
        $deprecations = [];
        $templates = 0;

        // Twig reports them from its own code at parse time, which PHPUnit does not count as a deprecation of the package.
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            foreach ([...$recipes, \dirname(__DIR__, 2).'/templates'] as $directory) {
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                    if ($file instanceof SplFileInfo && str_ends_with($file->getFilename(), '.twig')) {
                        ++$templates;
                        $twig->parse($twig->tokenize(new Source((string) file_get_contents($file->getPathname()), $file->getFilename(), $file->getPathname())));
                    }
                }
            }
        } finally {
            restore_error_handler();
        }

        self::assertGreaterThan(0, $templates);
        self::assertSame([], $deprecations);
    }
}
