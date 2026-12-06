<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\ValueObject\WikiLink;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Content::class)]
final class ContentTest extends TestCase
{
    use AssertsThrown;

    private function document(): Document
    {
        return new Document([
            new Block('h', 'header', ['text' => 'Intro [[Head]]', 'level' => 2]),
            new Block('l', 'list', ['style' => 'unordered', 'items' => [
                ['content' => 'First [[Item]]', 'meta' => [], 'items' => [['content' => 'Nested [[Deep]]', 'meta' => [], 'items' => []]]],
            ]]),
            new Block('c', 'code', ['code' => '[[NotALink]]']),
            new Block('t', 'toggle', ['text' => 'Toggle [[Toggle]]', 'open' => true, 'blocks' => [
                new Block('n', 'paragraph', ['text' => 'Inside [[Inside]]']),
            ]]),
            new Block('q', 'quote', ['text' => 'Quote', 'caption' => '[[Caption]]', 'alignment' => 'left']),
        ]);
    }

    public function testTheTextFieldsInReadingOrder(): void
    {
        self::assertSame(
            ['Intro [[Head]]', 'First [[Item]]', 'Nested [[Deep]]', 'Toggle [[Toggle]]', 'Inside [[Inside]]', 'Quote', '[[Caption]]'],
            new Content()->texts($this->document()),
        );
        self::assertSame([], new Content()->textsOf(new Block('c', 'code', ['code' => '[[x]]'])));
        self::assertSame(['Toggle [[Toggle]]'], new Content()->textsOf($this->document()->blocks[3]));
    }

    public function testTheLinksOfADocument(): void
    {
        $links = new Content()->links($this->document());

        self::assertSame(['head', 'item', 'deep', 'toggle', 'inside', 'caption'], array_map(static fn (WikiLink $link): string => $link->slug, $links));
        self::assertSame(['item', 'deep', 'toggle', 'inside', 'caption'], array_map(static fn (WikiLink $link): string => $link->slug, new Content(skippedTypes: ['header'])->links($this->document())));
    }

    public function testTheMostLinksOfADocument(): void
    {
        $document = new Document([
            new Block('a', 'paragraph', ['text' => str_repeat('[[A]] ', 300)]),
            new Block('b', 'paragraph', ['text' => str_repeat('[[B]] ', 300)]),
        ]);

        $links = new Content()->links($document);

        self::assertCount(500, $links);
        self::assertSame('b', $links[499]->slug);
    }

    public function testMappingTheTexts(): void
    {
        $seen = [];
        $mapped = new Content()->mapTexts($this->document(), static function (string $text, Block $block) use (&$seen): string {
            $seen[] = $block->id;

            return strtoupper($text);
        });

        self::assertSame(['h', 'l', 'l', 't', 'n', 'q', 'q'], $seen);
        self::assertSame(['INTRO [[HEAD]]', 'FIRST [[ITEM]]', 'NESTED [[DEEP]]', 'TOGGLE [[TOGGLE]]', 'INSIDE [[INSIDE]]', 'QUOTE', '[[CAPTION]]'], new Content()->texts($mapped));
        self::assertSame('[[NotALink]]', $mapped->blocks[2]->data['code']);
        self::assertSame('unordered', $mapped->blocks[1]->data['style']);
        self::assertSame(2, $mapped->blocks[0]->data['level']);
        self::assertSame('left', $mapped->blocks[4]->data['alignment']);
    }

    public function testEncodingAndDecoding(): void
    {
        $content = new Content();
        $json = $content->encode(new Document([new Block('a', 'paragraph', ['text' => 'x'])], 1_700_000_000_000));

        self::assertStringNotContainsString('time', $json);
        self::assertSame('x', $content->decode($json)->blocks[0]->data['text']);
        self::assertThrown(InvalidWiki::class, 'The content is not a valid UJO document', static fn (): Document => $content->decode('{'));
        self::assertThrown(InvalidWiki::class, 'The content is not a valid UJO document', static fn (): string => $content->encode(new Document([new Block('a', 'nope')])));
        self::assertThrown(InvalidWiki::class, 'The content of a page is at most 1048576 bytes', static fn (): string => $content->encode(new Document(array_map(static fn (int $i): Block => new Block('b'.$i, 'paragraph', ['text' => str_repeat('x', 19_000)]), range(1, 60)))));
    }
}
