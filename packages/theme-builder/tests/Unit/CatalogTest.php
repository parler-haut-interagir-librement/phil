<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Exception\ColorProblem;
use Phil\ThemeBuilder\Tests\Unit\Web\Page;
use Phil\ThemeBuilder\Web\ThemeFile;
use Phil\UxCss\Contrast\State;
use Phil\UxCss\Token\Scheme;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The texts of the page: the same in both languages, and one for each case the templates name by its value.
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

    public function testEachCaseHasItsText(): void
    {
        $english = $this->catalog('en');

        foreach (ColorProblem::cases() as $problem) {
            self::assertArrayHasKey('problem.'.$problem->value, $english);
        }

        foreach (Scheme::cases() as $scheme) {
            self::assertArrayHasKey('scheme.'.$scheme->value, $english);
            self::assertArrayHasKey('moved.'.$scheme->value, $english);
        }

        foreach (State::cases() as $state) {
            if (State::Rest !== $state) {
                self::assertArrayHasKey('state.'.$state->value, $english);
            }
        }

        foreach (ContrastTarget::cases() as $target) {
            self::assertArrayHasKey('contrast.'.$target->value, $english);
        }

        foreach (ThemeFile::cases() as $file) {
            self::assertArrayHasKey('files.'.$file->value, $english);
        }
    }

    /**
     * @return array<string, string>
     */
    private function catalog(string $locale): array
    {
        $texts = require Page::ROOT.'/translations/phil_theme_builder.'.$locale.'.php';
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
