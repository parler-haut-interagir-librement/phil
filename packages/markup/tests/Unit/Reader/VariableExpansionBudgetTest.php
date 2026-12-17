<?php

declare(strict_types=1);

namespace Phil\Markup\Tests\Unit\Reader;

use Closure;
use InvalidArgumentException;
use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Exception\MarkupException;
use Phil\Markup\Reader\BBCode\BBCodeReader;
use Phil\Markup\Reader\BBCode\Builder;
use Phil\Markup\Reader\Creole\CreoleReader;
use Phil\Markup\Reader\DokuWiki\DokuWikiReader;
use Phil\Markup\Reader\Markdown\Context;
use Phil\Markup\Reader\MarkupReader;
use Phil\Markup\Reader\MediaWiki\MediaWikiReader;
use Phil\Markup\Reader\Wiki\Pipeline;
use Phil\Markup\Reader\Wiki\Spans;
use Phil\Ujo\Html\HtmlRenderer;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Type\BlockTypeRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The budget of the variables of a BBCode or wiki source: every use of a variable counts the bytes of its value, and
 * the uses of a document add up to the `maxBytes` of its reader at most. A value of a few hundred kilobytes, used by
 * a reference of a dozen bytes thousands of times, otherwise grew a source under its ceiling into gigabytes.
 */
#[CoversClass(Context::class)]
#[CoversClass(Builder::class)]
#[CoversClass(Spans::class)]
#[CoversClass(Pipeline::class)]
#[CoversClass(BBCodeReader::class)]
#[CoversClass(MediaWikiReader::class)]
#[CoversClass(DokuWikiReader::class)]
#[CoversClass(CreoleReader::class)]
#[CoversClass(InputTooComplex::class)]
final class VariableExpansionBudgetTest extends TestCase
{
    private const string VALUE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /**
     * Each format with variables: a reader whose ceiling is 100 bytes, and the source defining a variable of 40 bytes
     * then using it a number of times.
     *
     * @return iterable<string, array{MarkupReader, Closure(int): string}>
     */
    public static function formats(): iterable
    {
        yield 'BBCode' => [new BBCodeReader(maxBytes: 100), static fn (int $uses): string => '[var=a]'.self::VALUE.'[/var]'.str_repeat('[var]a[/var]', $uses)];
        yield 'MediaWiki' => [new MediaWikiReader(maxBytes: 100), static fn (int $uses): string => '<var a="'.self::VALUE.'">'.str_repeat('<var a>', $uses)];
        yield 'MediaWiki, parser functions' => [new MediaWikiReader(maxBytes: 100), static fn (int $uses): string => '{{#vardefine:a|'.self::VALUE.'}}'.str_repeat('{{#var:a}}', $uses)];
        yield 'DokuWiki' => [new DokuWikiReader(maxBytes: 100), static fn (int $uses): string => '<var a="'.self::VALUE.'">'.str_repeat('<var a>', $uses)];
        yield 'Creole' => [new CreoleReader(maxBytes: 100), static fn (int $uses): string => '<<var a="'.self::VALUE.'">>'.str_repeat('<<var a>>', $uses)];
    }

    /**
     * Two uses expand to 80 bytes, under the ceiling of 100; a third takes them to 120, and the source is refused.
     *
     * @param Closure(int): string $source
     */
    #[DataProvider('formats')]
    public function testTheUsesOfAVariableAddUpToTheCeilingOfTheReader(MarkupReader $reader, Closure $source): void
    {
        self::assertSame('<p class="ujo-paragraph">'.str_repeat(self::VALUE, 2).'</p>', HtmlRenderer::default()->render($reader->read($source(2))->document));

        try {
            $reader->read($source(3));
            self::fail('Three uses of a variable of 40 bytes were read under a ceiling of 100.');
        } catch (InputTooComplex $inputTooComplex) {
            self::assertSame('The variables of the input expand to more than 100 bytes.', $inputTooComplex->getMessage());
            self::assertSame('expansion', $inputTooComplex->budget);
            self::assertSame(100, $inputTooComplex->limit);
            self::assertInstanceOf(MarkupException::class, $inputTooComplex);
            self::assertInstanceOf(InvalidArgumentException::class, $inputTooComplex);
        }
    }

    /**
     * Under the default ceiling of a megabyte, a value of a kilobyte used two thousand times is refused before it is
     * copied two thousand times; a variable never defined expands to nothing and counts nothing.
     */
    public function testTheDefaultCeilingRefusesAValueUsedThousandsOfTimes(): void
    {
        self::assertSame(1_048_576, MarkupReader::DEFAULT_MAX_BYTES);
        $value = str_repeat('x', 1_024);
        // The normalizer of a stored document refuses a paragraph of 100 000 characters: the reading is what is held here.
        $reader = new BBCodeReader(normalizer: new Normalizer(BlockTypeRegistry::default(), maxHtmlLength: \PHP_INT_MAX));

        $reader->read('[var=a]'.$value.'[/var]'.str_repeat('[var]a[/var]', 1_024).str_repeat('[var]b[/var]', 10_000));

        $this->expectException(InputTooComplex::class);
        $this->expectExceptionMessageIsOrContains('The variables of the input expand to more than 1048576 bytes.');

        $reader->read('[var=a]'.$value.'[/var]'.str_repeat('[var]a[/var]', 1_025));
    }

    public function testAContextCountsTheBytesExpandedAcrossUses(): void
    {
        $context = new Context(false, maxExpandedBytes: 5);

        self::assertSame(MarkupReader::DEFAULT_MAX_BYTES, new Context(false)->maxExpandedBytes);
        self::assertSame('ab', $context->expand('ab'));
        self::assertSame('abc', $context->expand('abc'));

        $this->expectException(InputTooComplex::class);

        $context->expand('d');
    }
}
