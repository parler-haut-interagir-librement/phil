<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit;

use Phil\TranslationUi\Domain\Enum\PublicationState;
use Phil\TranslationUi\Domain\Enum\QueueFilter;
use Phil\TranslationUi\Domain\Enum\SegmentAction;
use Phil\TranslationUi\Domain\Enum\Standing;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The texts of the pages, in the two languages.
 */
#[CoversNothing]
final class TextsTest extends TestCase
{
    public function testTheTwoLanguagesHaveTheSameTexts(): void
    {
        $english = $this->texts('en');
        $french = $this->texts('fr');

        self::assertSame(array_keys($english), array_keys($french));

        foreach ($english as $key => $text) {
            preg_match_all('/%[a-z]+%/', $text, $names);
            preg_match_all('/%[a-z]+%/', $french[$key], $frenchNames);
            self::assertEqualsCanonicalizing($names[0], $frenchNames[0], $key);
            self::assertDoesNotMatchRegularExpression("/ !|'/", $french[$key], $key);
        }
    }

    /**
     * Each key the code and the templates name exists, and each one that exists is named.
     */
    public function testEachKeyIsWrittenAndUsed(): void
    {
        $texts = $this->texts('en');
        $used = [];

        foreach (Finder::create()->files()->in([$this->root().'/src', $this->root().'/templates'])->name(['*.php', '*.twig']) as $file) {
            preg_match_all("/'([a-z_]+\\.[a-z_-]+)'/", $file->getContents(), $keys);

            foreach ($keys[1] as $key) {
                $used[$key] = $file->getRelativePathname();
            }
        }

        foreach ([['standing', Standing::cases()], ['filter', QueueFilter::cases()], ['filter_help', QueueFilter::cases()], ['publication_state', PublicationState::cases()], ['done', SegmentAction::cases()]] as [$prefix, $cases]) {
            foreach ($cases as $case) {
                $used[$prefix.'.'.$case->value] = $prefix;
            }
        }

        foreach (['zero', 'one', 'two', 'few', 'many', 'other'] as $category) {
            $used['category.'.$category] = 'category';
        }

        foreach (['number', 'category', 'text'] as $column) {
            $used['plural.'.$column] = 'plural';
        }

        $unused = array_filter(array_keys(array_diff_key($texts, $used)), static fn (string $key): bool => !str_starts_with($key, 'check.'));
        self::assertSame([], array_values($unused), 'written and used nowhere');
        self::assertSame([], array_diff_key(array_filter($used, static fn (string $key): bool => 'phil_translation_ui.documents' !== $key, \ARRAY_FILTER_USE_KEY), $texts), 'used and written nowhere');
    }

    /**
     * @return array<string, string>
     */
    private function texts(string $language): array
    {
        $texts = require $this->root().'/translations/phil_translation_ui.'.$language.'.php';
        self::assertIsArray($texts);
        $read = [];

        foreach ($texts as $key => $text) {
            self::assertIsString($key);
            self::assertIsString($text);
            $read[$key] = $text;
        }

        return $read;
    }

    private function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
