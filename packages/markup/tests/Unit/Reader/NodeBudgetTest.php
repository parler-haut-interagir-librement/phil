<?php

declare(strict_types=1);

namespace Phil\Markup\Tests\Unit\Reader;

use Closure;
use Phil\Markup\Adapter\DefaultCompiler;
use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Exception\MarkupException;
use Phil\Markup\MarkupFormat;
use Phil\Markup\Reader\BBCode\BBCodeReader;
use Phil\Markup\Reader\BBCode\Parser;
use Phil\Markup\Reader\Html\HtmlReader;
use Phil\Markup\Reader\Markdown\BlockParser;
use Phil\Markup\Reader\Markdown\Context;
use Phil\Markup\Reader\Markdown\InlineParser;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Markup\Reader\MarkupReader;
use Phil\Markup\Reader\RawNormalizer;
use Phil\Markup\Reader\Text\TextReader;
use Phil\Markup\Reader\Wiki\Pipeline;
use Phil\Ujo\Exception\InputTooComplex as InlineTooComplex;
use Phil\Ujo\Exception\InvalidDocument;
use Phil\Ujo\Html\InlineSanitizer;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Schema\Integer;
use Phil\Ujo\Schema\Property;
use Phil\Ujo\Schema\Shape;
use Phil\Ujo\Type\BlockType;
use Phil\Ujo\Type\BlockTypeRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The nodes a source of Markdown or BBCode is parsed into, bounded as they are read — a megabyte of `[*]` took 400 MB —,
 * and the limits of `phil/ujo` on the document any source makes, refused as the source's doing and not as a fault.
 */
#[CoversClass(MarkdownReader::class)]
#[CoversClass(BBCodeReader::class)]
#[CoversClass(HtmlReader::class)]
#[CoversClass(TextReader::class)]
#[CoversClass(Pipeline::class)]
#[CoversClass(BlockParser::class)]
#[CoversClass(InlineParser::class)]
#[CoversClass(Context::class)]
#[CoversClass(Parser::class)]
#[CoversClass(RawNormalizer::class)]
#[CoversClass(DefaultCompiler::class)]
#[CoversClass(InputTooComplex::class)]
final class NodeBudgetTest extends TestCase
{
    /**
     * Sources, each with the nodes it is parsed into.
     *
     * @return iterable<string, array{MarkupFormat, string, int<2, max>}>
     */
    public static function sources(): iterable
    {
        yield 'Markdown, paragraphs' => [MarkupFormat::Markdown, "a\n\nb\n\nc", 3];
        yield 'Markdown, a list, its items and their paragraphs' => [MarkupFormat::Markdown, "- a\n- b", 5];
        yield 'Markdown, delimiters' => [MarkupFormat::Markdown, '*a* b', 3];
        yield 'Markdown, delimiters that pair with nothing' => [MarkupFormat::Markdown, '*a *b', 3];
        yield 'BBCode, items, a list and a rule' => [MarkupFormat::BBCode, '[list][*]a[*]b[/list][hr]', 4];
        yield 'BBCode, inline and verbatim tags' => [MarkupFormat::BBCode, '[b]a[/b][code]b[/code]', 2];
        yield 'BBCode, rows and cells count apart' => [MarkupFormat::BBCode, '[table][tr][td]a[td]b[tr][th]c[/table][b]d[/b]', 2];
    }

    /**
     * @param int<2, max> $nodes
     */
    #[DataProvider('sources')]
    public function testASourceOfOneNodeMoreThanTheBudgetIsRefused(MarkupFormat $format, string $source, int $nodes): void
    {
        self::assertNotSame([], new DefaultCompiler(maxNodes: $nodes)->reader($format)->read($source)->document->blocks);

        $refused = $this->refusal(static fn (): mixed => new DefaultCompiler(maxNodes: $nodes - 1)->reader($format)->read($source));

        self::assertSame('nodes', $refused->budget);
        self::assertSame($nodes - 1, $refused->limit);
        self::assertSame(\sprintf('The input holds more than %d tags, blocks and inline elements.', $nodes - 1), $refused->getMessage());
        self::assertNull($refused->getPrevious());
    }

    public function testTheDefaultBudgetIsTheSameForEachReader(): void
    {
        self::assertSame(32_768, MarkupReader::DEFAULT_MAX_NODES);

        $items = '[list]'.str_repeat('[*]', 32_767);
        $delimiters = str_repeat('*a ', 32_767);

        foreach ([MarkupFormat::BBCode, MarkupFormat::Markdown] as $format) {
            $source = MarkupFormat::BBCode === $format ? $items : $delimiters;
            $more = MarkupFormat::BBCode === $format ? '[*]' : '*a';
            $own = MarkupFormat::BBCode === $format ? new BBCodeReader() : new MarkdownReader();

            foreach ([$own, new DefaultCompiler()->reader($format)] as $reader) {
                self::assertCount(1, $reader->read($source)->document->blocks);
                self::assertSame(32_768, $this->refusal(static fn (): mixed => $reader->read($source.$more))->limit);
            }
        }

        self::assertCount(32_768, new Parser()->parse(str_repeat('[hr]', 32_768))->children);
        self::assertSame('nodes', $this->refusal(static fn (): mixed => new Parser()->parse(str_repeat('[hr]', 32_769)))->budget);
    }

    public function testTheOtherFormatsHaveNoBudgetOfNodes(): void
    {
        $compiler = new DefaultCompiler(maxNodes: 1);

        self::assertCount(2, $compiler->reader(MarkupFormat::MediaWiki)->read("a\n\nb")->document->blocks);
        self::assertCount(2, $compiler->reader(MarkupFormat::Html)->read('<p>a</p><p>b</p>')->document->blocks);
    }

    /**
     * @return iterable<string, array{MarkupFormat}>
     */
    public static function written(): iterable
    {
        foreach (MarkupFormat::cases() as $format) {
            if (MarkupFormat::Ujo !== $format) {
                yield $format->value => [$format];
            }
        }
    }

    /**
     * A text longer than a field takes, and blocks more than a document holds, in every written format.
     */
    #[DataProvider('written')]
    public function testADocumentPastALimitOfUjoIsRefusedAsTheSource(MarkupFormat $format): void
    {
        $reader = new DefaultCompiler()->reader($format);
        $paragraph = MarkupFormat::Html === $format ? '<p>a</p>' : "a\n\n";

        $long = $this->refusal(static fn (): mixed => $reader->read(str_repeat('a', 100_001)));

        self::assertSame('document', $long->budget);
        self::assertSame(100_000, $long->limit);
        self::assertSame('The input makes a document past one of its limits, 100000.', $long->getMessage());
        self::assertInstanceOf(InvalidDocument::class, $long->getPrevious());
        self::assertSame(10_000, $this->refusal(static fn (): mixed => $reader->read(str_repeat($paragraph, 10_001)))->limit);
    }

    public function testTheTagsOfAFieldPastTheBudgetOfUjoAreRefusedAsTheSource(): void
    {
        $reader = new BBCodeReader(normalizer: new Normalizer(sanitizer: new InlineSanitizer(maxTokens: 3)));
        $refused = $this->refusal(static fn (): mixed => $reader->read('[b]a[/b][i]b[/i]'));

        self::assertSame('document', $refused->budget);
        self::assertSame(3, $refused->limit);
        self::assertInstanceOf(InlineTooComplex::class, $refused->getPrevious());
    }

    /**
     * A block whose data the normalizer refuses is a fault of the reader, which must not pass for the source's.
     */
    public function testADocumentRefusedForAnotherReasonStaysAnInvalidDocument(): void
    {
        $this->expectException(InvalidDocument::class);

        $paragraph = new BlockType('paragraph', new Shape(['text' => Property::required(new Integer())]));

        new MarkdownReader(normalizer: new Normalizer(new BlockTypeRegistry($paragraph)))->read('a');
    }

    /**
     * @param Closure(): mixed $read
     */
    private function refusal(Closure $read): InputTooComplex
    {
        try {
            $read();
        } catch (InputTooComplex $inputTooComplex) {
            self::assertInstanceOf(MarkupException::class, $inputTooComplex);

            return $inputTooComplex;
        }

        self::fail('The source was read.');
    }
}
