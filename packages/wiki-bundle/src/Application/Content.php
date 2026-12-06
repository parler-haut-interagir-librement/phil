<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Exception\UjoException;
use Phil\Ujo\Ujo;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\LinkSyntax;
use Phil\WikiBundle\Domain\ValueObject\WikiLink;

/**
 * The content of the pages: UJO (Universal JSON Output) documents checked and written by phil/ujo, and the text fields
 * of their blocks, in which the `[[ ]]` links are written and the titles are linked.
 *
 * The text fields are the strings under the keys that hold text — `text`, `content`, `caption`, `title`, `message` —
 * and the strings of a list, at any depth of a block's data; the blocks of the skipped types, code for instance, are
 * never read.
 */
final readonly class Content
{
    /** The keys of the data of a block whose strings are text. */
    public const array TEXT_KEYS = ['text', 'content', 'caption', 'title', 'message'];

    public const array SKIPPED_TYPES = ['code', 'raw'];

    private Ujo $ujo;

    /**
     * @param list<string> $skippedTypes the block types whose text holds no link
     */
    public function __construct(
        ?Ujo $ujo = null,
        public array $skippedTypes = self::SKIPPED_TYPES,
    ) {
        $this->ujo = $ujo ?? new Ujo();
    }

    /**
     * The UJO JSON of a document, checked, without the time it was saved: two saves of the same blocks read the same.
     *
     * @throws InvalidWiki when phil/ujo refuses the document, or its JSON is longer than the longest content
     */
    public function encode(Document $document): string
    {
        try {
            $json = $this->ujo->encode(new Document($document->blocks, null, $document->version));
        } catch (UjoException $ujoException) {
            throw InvalidWiki::because('The content is not a valid UJO document: '.$ujoException->getMessage());
        }

        if (\strlen($json) > Identifier::MAX_CONTENT_BYTES) {
            throw InvalidWiki::because(\sprintf('The content of a page is at most %d bytes of UJO JSON.', Identifier::MAX_CONTENT_BYTES));
        }

        return $json;
    }

    /**
     * @throws InvalidWiki when phil/ujo refuses the JSON
     */
    public function decode(string $json): Document
    {
        try {
            return $this->ujo->decode($json);
        } catch (UjoException $ujoException) {
            throw InvalidWiki::because('The content is not a valid UJO document: '.$ujoException->getMessage());
        }
    }

    /**
     * The links written in the text fields of a document, in reading order, at most the most links.
     *
     * @return list<WikiLink>
     */
    public function links(Document $document): array
    {
        $links = [];

        foreach ($this->texts($document) as $text) {
            foreach (LinkSyntax::find($text, true) as $link) {
                $links[] = $link;

                if (\count($links) >= LinkSyntax::MAX_LINKS) {
                    return $links;
                }
            }
        }

        return $links;
    }

    /**
     * Every text field of the blocks of a document, in reading order.
     *
     * @return list<string>
     */
    public function texts(Document $document): array
    {
        $texts = [];

        foreach ($document->walk() as $block) {
            array_push($texts, ...$this->textsOf($block));
        }

        return $texts;
    }

    /**
     * The text fields of one block, without those of the blocks it holds; none for a block of a skipped type.
     *
     * @return list<string>
     */
    public function textsOf(Block $block): array
    {
        $texts = [];

        if ($this->reads($block)) {
            self::collect($block->data, false, $texts);
        }

        return $texts;
    }

    /**
     * A copy of the document in which each text field of each block read went through the change.
     *
     * @param callable(string, Block): string $change
     */
    public function mapTexts(Document $document, callable $change): Document
    {
        return $document->withBlocks(array_map(fn (Block $block): Block => $this->mapBlock($block, $change), $document->blocks));
    }

    public function reads(Block $block): bool
    {
        return !\in_array($block->type, $this->skippedTypes, true);
    }

    /**
     * @param callable(string, Block): string $change
     */
    private function mapBlock(Block $block, callable $change): Block
    {
        return new Block($block->id, $block->type, $this->mapData($block->data, $block, $change, false), $block->tunes);
    }

    /**
     * @param array<array-key, mixed>         $data
     * @param callable(string, Block): string $change
     *
     * @return array<array-key, mixed>
     */
    private function mapData(array $data, Block $block, callable $change, bool $text): array
    {
        foreach ($data as $key => $value) {
            $isText = \is_int($key) ? $text : \in_array($key, self::TEXT_KEYS, true);

            if ($value instanceof Block) {
                $data[$key] = $this->mapBlock($value, $change);
            } elseif (\is_array($value)) {
                $data[$key] = $this->mapData($value, $block, $change, $isText || 'items' === $key);
            } elseif (\is_string($value) && $isText && $this->reads($block)) {
                $data[$key] = $change($value, $block);
            }
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string>            $texts
     */
    private static function collect(array $data, bool $text, array &$texts): void
    {
        foreach ($data as $key => $value) {
            $isText = \is_int($key) ? $text : \in_array($key, self::TEXT_KEYS, true);

            if ($value instanceof Block) {
                continue;
            }

            if (\is_array($value)) {
                self::collect($value, $isText || 'items' === $key, $texts);
            } elseif (\is_string($value) && $isText) {
                $texts[] = $value;
            }
        }
    }
}
