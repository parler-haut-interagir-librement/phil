<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Json\JsonDecoder;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Ujo;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\ValueObject\WikiLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bounds of a content, the messages of its refusals and the way its text fields are found.
 */
#[CoversClass(Content::class)]
final class ContentLimitsTest extends TestCase
{
    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (InvalidWiki $invalidWiki) {
            return $invalidWiki->getMessage();
        }

        self::fail('Nothing was refused.');
    }

    public function testAContentOfTheMostBytesIsKept(): void
    {
        $content = new Content(new Ujo(new Normalizer(maxHtmlLength: 2 * Identifier::MAX_CONTENT_BYTES)));
        $empty = \strlen($content->encode(new Document([new Block('p', 'paragraph', ['text' => ''])])));

        $json = $content->encode(new Document([new Block('p', 'paragraph', ['text' => str_repeat('a', Identifier::MAX_CONTENT_BYTES - $empty)])]));

        self::assertSame(Identifier::MAX_CONTENT_BYTES, \strlen($json));
        self::assertSame(
            'The content of a page is at most 1048576 bytes of UJO JSON.',
            $this->refusal(static fn (): string => $content->encode(new Document([new Block('p', 'paragraph', ['text' => str_repeat('a', Identifier::MAX_CONTENT_BYTES - $empty + 1)])]))),
        );
    }

    public function testTheRefusalsOfTheEditorStateWhyAfterTheirReason(): void
    {
        $content = new Content(new Ujo(new Normalizer(maxBlocks: 1), decoder: new JsonDecoder(maxBytes: 8)));

        $encoding = $this->refusal(static fn (): string => $content->encode(new Document([new Block('a', 'paragraph', ['text' => 'x']), new Block('b', 'paragraph', ['text' => 'y'])])));
        $decoding = $this->refusal(static fn (): Document => $content->decode('{"blocks":[]}'));

        self::assertMatchesRegularExpression('/^The content is not a valid UJO document: \S.*\S$/', $encoding);
        self::assertMatchesRegularExpression('/^The content is not a valid UJO document: \S.*\S$/', $decoding);
    }

    public function testTheLinksAreReadWithTheirCharacterReferencesDecoded(): void
    {
        $links = new Content()->links(new Document([new Block('p', 'paragraph', ['text' => 'See [[Fish &amp; Chips]] and [[Tom&apos;s]]'])]));

        self::assertSame(['Fish & Chips', "Tom's"], array_map(static fn (WikiLink $link): string => $link->title, $links));
    }

    public function testABlockIsReadUnlessItsTypeIsSkipped(): void
    {
        $content = new Content();

        self::assertTrue($content->reads(new Block('p', 'paragraph')));
        self::assertFalse($content->reads(new Block('c', 'code')));
        self::assertTrue(new Content(skippedTypes: [])->reads(new Block('c', 'code')));
    }

    private function map(): Block
    {
        return new Block('m', 'custom', [
            'x',
            'y',
            'text' => ['a', 'b'],
            'items' => ['c', ['content' => 'd', 'other' => 'no']],
            'other' => ['e', 'f'],
            'meta' => ['k' => 'g'],
        ]);
    }

    public function testOnlyTheTextFieldsAndTheItemsOfAListAreTexts(): void
    {
        self::assertSame(['a', 'b', 'c', 'd'], new Content()->textsOf($this->map()));
    }

    public function testOnlyTheTextFieldsAndTheItemsOfAListAreMapped(): void
    {
        $mapped = new Content()->mapTexts(new Document([$this->map()]), static fn (string $text): string => strtoupper($text));

        self::assertSame([
            'x',
            'y',
            'text' => ['A', 'B'],
            'items' => ['C', ['content' => 'D', 'other' => 'no']],
            'other' => ['e', 'f'],
            'meta' => ['k' => 'g'],
        ], $mapped->blocks[0]->data);
    }

    public function testABlockHeldByABlockDoesNotEndTheReadingOfItsData(): void
    {
        $block = new Block('w', 'custom', ['child' => new Block('i', 'paragraph', ['text' => 'inside']), 'text' => 'after']);

        self::assertSame(['after'], new Content()->textsOf($block));

        $mapped = new Content()->mapTexts(new Document([$block]), static fn (string $text): string => strtoupper($text));
        self::assertSame('AFTER', $mapped->blocks[0]->data['text']);
        $child = $mapped->blocks[0]->data['child'];
        self::assertInstanceOf(Block::class, $child);
        self::assertSame('INSIDE', $child->data['text']);
    }
}
