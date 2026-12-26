<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit;

use Phil\UserLists\RepliesPolicy;
use Phil\UserLists\Visibility;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The texts of the pages in every language: the same keys, and each key a template or a controller names.
 */
#[CoversNothing]
final class CatalogTest extends TestCase
{
    private const string ROOT = __DIR__.'/../..';

    #[DataProvider('languages')]
    public function testEveryKeyThePagesNameHasItsText(string $language): void
    {
        $sources = '';

        foreach ([...(array) glob(self::ROOT.'/templates/*.twig'), ...(array) glob(self::ROOT.'/src/Infrastructure/Http/*.php')] as $file) {
            $sources .= file_get_contents((string) $file);
        }

        preg_match_all("/'((?:index|list|add|feed|pages|form|error)\\.[a-z_.]+|saved)'/", $sources, $found);
        $named = $found[1];

        foreach (Visibility::cases() as $visibility) {
            $named[] = 'visibility.'.$visibility->value;
            $named[] = 'visibility.short.'.$visibility->value;
        }

        foreach (RepliesPolicy::cases() as $policy) {
            $named[] = 'replies.'.$policy->value;
        }

        self::assertEqualsCanonicalizing(array_values(array_unique($named)), array_keys($this->catalog($language)));
    }

    #[DataProvider('languages')]
    public function testEveryTextTakesTheSameParametersAsInEnglish(string $language): void
    {
        $parameters = static fn (string $text): array => preg_match_all('/%[a-z]+%/', $text, $found) > 0 ? array_values(array_unique($found[0])) : [];
        $texts = $this->catalog($language);

        foreach ($this->catalog('en') as $key => $english) {
            self::assertEqualsCanonicalizing($parameters($english), $parameters($texts[$key] ?? ''), $key);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en'];

        yield 'French' => ['fr'];
    }

    /**
     * @return array<string, string>
     */
    private function catalog(string $language): array
    {
        $catalog = require self::ROOT.'/translations/phil_user_lists.'.$language.'.php';
        self::assertIsArray($catalog);
        $texts = [];

        foreach ($catalog as $key => $text) {
            self::assertIsString($key);
            self::assertIsString($text);
            $texts[$key] = $text;
        }

        return $texts;
    }
}
