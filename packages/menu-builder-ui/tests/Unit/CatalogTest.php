<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit;

use Phil\MenuBuilderUi\Tests\Unit\Infrastructure\EditorPages;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The texts of the pages: the same in both languages, and each one the code, the templates or the script names.
 */
#[CoversNothing]
final class CatalogTest extends TestCase
{
    public function testBothLanguagesSayTheSameThings(): void
    {
        $english = $this->catalog('en');
        $french = $this->catalog('fr');

        self::assertSame(array_keys($english), array_keys($french));

        foreach ($english as $key => $text) {
            self::assertSame($this->placeholders($text), $this->placeholders($french[$key]), $key);
        }
    }

    public function testEachTextNamedExistsAndEachOneIsNamed(): void
    {
        $named = [];

        foreach (['src/*.php', 'src/*/*.php', 'src/*/*/*.php', 'templates/*.twig'] as $files) {
            foreach ((array) glob(EditorPages::ROOT.'/'.$files) as $file) {
                preg_match_all("/'((?:index|edit|entry|field|button|reset|done|status|notice|error|problem)\\.[a-z_]*[a-z])'/", (string) file_get_contents((string) $file), $matches);
                $named = [...$named, ...$matches[1]];
            }
        }

        // Those whose name is put together.
        foreach (['up', 'down', 'in', 'out'] as $move) {
            $named = [...$named, 'button.'.$move, 'status.stuck_'.$move];
        }

        $named = array_values(array_unique([...$named, 'done.saved', 'done.reset']));
        $keys = array_keys($this->catalog('en'));
        sort($named);
        sort($keys);

        self::assertSame($keys, $named);
    }

    /**
     * @return array<string, string>
     */
    private function catalog(string $locale): array
    {
        $texts = require EditorPages::ROOT.'/translations/phil_menu_builder_ui.'.$locale.'.php';
        self::assertIsArray($texts);
        $catalog = [];

        foreach ($texts as $key => $text) {
            self::assertIsString($key);
            self::assertIsString($text);
            $catalog[$key] = $text;
        }

        return $catalog;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/%[a-z]+%/', $text, $matches);
        $names = array_unique($matches[0]);
        sort($names);

        return $names;
    }
}
