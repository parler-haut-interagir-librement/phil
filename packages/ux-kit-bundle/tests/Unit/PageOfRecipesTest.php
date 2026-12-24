<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The page of the browser tests shows every recipe of the kit: axe-core audits each of its sections, so a recipe that
 * is not on it is never audited.
 */
#[CoversNothing]
final class PageOfRecipesTest extends TestCase
{
    private const string KIT = __DIR__.'/../..';

    public function testThePageShowsEveryRecipe(): void
    {
        $page = (string) file_get_contents(self::KIT.'/tests/Browser/resources/page.html.twig');
        $manifests = glob(self::KIT.'/*/manifest.json');
        self::assertIsArray($manifests);
        self::assertNotSame([], $manifests);
        $missing = [];

        foreach ($manifests as $manifest) {
            $recipe = basename(\dirname($manifest));
            $component = str_replace(' ', '', ucwords(str_replace('-', ' ', $recipe)));
            self::assertFileExists(self::KIT.'/'.$recipe.'/templates/components/'.$component.'.html.twig');

            if (1 !== preg_match('/(?:<twig:|component\(\')'.$component.'[\s>\']/', $page)) {
                $missing[] = $recipe;
            }
        }

        self::assertSame([], $missing);
    }
}
