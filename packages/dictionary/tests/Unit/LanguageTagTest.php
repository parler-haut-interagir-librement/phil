<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\LanguageTag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LanguageTag::class)]
#[CoversClass(InvalidLexicalData::class)]
final class LanguageTagTest extends TestCase
{
    public function testALookupFallsBackFromThePreciseTagToItsLanguage(): void
    {
        self::assertSame(['fr'], LanguageTag::fallbacks('fr'));
        self::assertSame(['fr-ca', 'fr'], LanguageTag::fallbacks('fr-CA'));
        self::assertSame(['sr-latn-rs', 'sr-latn', 'sr'], LanguageTag::fallbacks('SR-Latn-RS'));
        self::assertSame(['tlh-x-q', 'tlh-x', 'tlh'], LanguageTag::fallbacks('tlh-x-q'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTags(): iterable
    {
        yield 'an empty tag' => [''];
        yield 'a one-letter language' => ['f'];
        yield 'a four-letter language' => ['fran'];
        yield 'an underscore' => ['fr_CA'];
        yield 'a trailing hyphen' => ['fr-'];
        yield 'a subtag of nine characters' => ['fr-abcdefghi'];
        yield 'a text before the tag' => ['x fr'];
        yield 'a text after the tag' => ["fr\n"];
    }

    #[DataProvider('invalidTags')]
    public function testATagThatIsNotBcp47IsRefused(string $tag): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs(\sprintf('A language is named by a BCP 47 tag, such as "fr" or "fr-CA"; got "%s".', $tag));

        LanguageTag::fallbacks($tag);
    }
}
