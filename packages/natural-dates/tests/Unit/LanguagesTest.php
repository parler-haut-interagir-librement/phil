<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Tests\Unit;

use Phil\NaturalDates\DateReader;
use Phil\NaturalDates\Exception\InvalidLanguage;
use Phil\NaturalDates\Exception\UnsupportedLanguage;
use Phil\NaturalDates\Internal\Lexicon;
use Phil\NaturalDates\Language;
use Phil\NaturalDates\Language\English;
use Phil\NaturalDates\Language\French;
use Phil\NaturalDates\Reading;
use Phil\NaturalDates\Word;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateReader::class)]
#[CoversClass(Lexicon::class)]
#[CoversClass(UnsupportedLanguage::class)]
final class LanguagesTest extends TestCase
{
    public function testItReadsFrenchAndEnglishByDefault(): void
    {
        $reader = new DateReader();

        self::assertSame(['fr', 'en'], $reader->languages());
        self::assertInstanceOf(French::class, $reader->language('fr-CA'));
        self::assertInstanceOf(French::class, $reader->language('FR_ca'));
        self::assertInstanceOf(English::class, $reader->language('en'));
        self::assertSame(['en'], new DateReader(new English())->languages());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedTags(): iterable
    {
        yield 'German' => ['de-DE'];
        yield 'empty' => [''];
        yield 'a region alone' => ['-CA'];
    }

    #[DataProvider('unsupportedTags')]
    public function testAnUnsupportedLanguageIsRefused(string $tag): void
    {
        try {
            new DateReader()->read('demain', Context::of($tag));
            self::fail('The text was read.');
        } catch (UnsupportedLanguage $unsupportedLanguage) {
            self::assertSame($tag, $unsupportedLanguage->tag);
            self::assertSame(\sprintf('No language reads the tag "%s".', $tag), $unsupportedLanguage->getMessage());
        }
    }

    public function testALanguageIsAddedByItsWords(): void
    {
        $reader = new DateReader($this->language('es', ['MAÑANA' => Word::dayOffset(1), 'pasado mañana por la tarde ya' => Word::dayOffset(2)]));

        self::assertSame('2026-11-13', $reader->read('mañana', Context::of('es-MX'))->start->format('Y-m-d'));
        self::assertSame('2026-11-14', $reader->read('pasado manana por la tarde ya', Context::of('es'))->start->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{list<Language>, string}>
     */
    public static function invalidLanguages(): iterable
    {
        $self = new self('invalid');

        yield 'an uppercase code' => [[$self->language('FR', [])], 'The language code "FR" is not two or three lowercase letters given once.'];
        yield 'a one-letter code' => [[$self->language('f', [])], 'The language code "f" is not two or three lowercase letters given once.'];
        yield 'a four-letter code' => [[$self->language('fran', [])], 'The language code "fran" is not two or three lowercase letters given once.'];
        yield 'a code with a region' => [[$self->language('fr-ca', [])], 'The language code "fr-ca" is not two or three lowercase letters given once.'];
        yield 'a code given twice' => [[new French(), new French()], 'The language code "fr" is not two or three lowercase letters given once.'];
        yield 'a digit' => [[$self->language('xx', ['1st' => Word::ordinal(1)])], 'The phrase "1st" of the language "xx" is not lowercase words.'];
        yield 'two spaces' => [[$self->language('xx', ['a  b' => Word::filler()])], 'The phrase "a  b" of the language "xx" is not lowercase words.'];
        yield 'a trailing space' => [[$self->language('xx', ['ab ' => Word::filler()])], 'The phrase "ab " of the language "xx" is not lowercase words.'];
        yield 'a leading dash' => [[$self->language('xx', ['-ab' => Word::filler()])], 'The phrase "-ab" of the language "xx" is not lowercase words.'];
        yield 'a phrase named twice' => [[$self->language('xx', ['été' => Word::filler(), 'ete' => Word::filler()])], 'The phrase "ete" of the language "xx" is named twice.'];
        yield 'a date' => [[$self->language('xx', ['noel' => Word::date(2026, 12, 25)])], 'The phrase "noel" of the language "xx" means what only the tokenizer reads.'];
        yield 'a dash' => [[$self->language('xx', ['to' => Word::dash()])], 'The phrase "to" of the language "xx" means what only the tokenizer reads.'];
    }

    /**
     * @param list<Language> $languages
     */
    #[DataProvider('invalidLanguages')]
    public function testALanguageTheReaderCannotUseIsAMistakeInCode(array $languages, string $message): void
    {
        $this->expectExceptionObject(new InvalidLanguage($message));

        new DateReader(...$languages);
    }

    /**
     * @param array<string, Word> $words
     */
    private function language(string $code, array $words): Language
    {
        return new readonly class($code, $words) implements Language {
            /**
             * @param array<string, Word> $words
             */
            public function __construct(
                private string $code,
                private array $words,
            ) {
            }

            public function code(): string
            {
                return $this->code;
            }

            public function words(): array
            {
                return $this->words;
            }

            public function describe(Reading $reading): string
            {
                return $reading->start->format('Y-m-d');
            }

            public function question(Reading $reading): string
            {
                return $this->describe($reading).'?';
            }
        };
    }
}
