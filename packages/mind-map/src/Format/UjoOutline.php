<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Random\Randomizer;

/**
 * A mind map as a UJO document: one list block nesting the topics, the root its one top item. Rendered by `phil/ujo`,
 * it is the map read as a list, by keyboard and by screen reader alike. A UJO list item holds no id and no fold: a
 * map read gets fresh ids, its topics unfolded.
 */
final class UjoOutline
{
    /**
     * The document of one list block, whose id is the root's.
     */
    public static function toDocument(MindMap $map): Document
    {
        return new Document([new Block($map->root->id, 'list', [
            'style' => 'unordered',
            'meta' => [],
            'items' => [self::item($map->root)],
        ])]);
    }

    /**
     * Reads the first list block of the document: its one top item is the root; several become the children of a root
     * named by a header block before the list. Item texts are read as plain text, their inline markup dropped. Pass a
     * document `phil/ujo` has decoded, so that its blocks are checked.
     *
     * @param Randomizer|null $randomizer draws the ids; a seeded one makes those of a test foreseeable
     *
     * @throws InvalidMindMap when the document holds neither a list nor a header, an item has no text, or several top
     *                        items lack a header
     */
    public static function fromDocument(Document $document, ?Randomizer $randomizer = null): MindMap
    {
        $title = null;
        $tops = [];

        foreach ($document->blocks as $index => $block) {
            if ('header' === $block->type && null === $title) {
                $title = self::text($block->data['text'] ?? null);
            } elseif ('list' === $block->type) {
                $tops = self::drafts($block->data['items'] ?? null, \sprintf('blocks[%d].items', $index), new TopicBudget());

                break;
            }
        }

        return Draft::mindMap($tops, 1 === \count($tops) ? null : $title, $randomizer);
    }

    /**
     * @return array{content: string, meta: array{}, items: list<array<string, mixed>>}
     */
    private static function item(Topic $topic): array
    {
        return [
            'content' => htmlspecialchars($topic->text, \ENT_QUOTES),
            'meta' => [],
            'items' => array_map(self::item(...), $topic->children),
        ];
    }

    /**
     * @return list<Draft>
     */
    private static function drafts(mixed $items, string $path, TopicBudget $budget): array
    {
        if (!\is_array($items)) {
            throw InvalidMindMap::at($path, 'the items of a list are a list');
        }

        $drafts = [];

        foreach (array_values($items) as $index => $item) {
            $itemPath = \sprintf('%s[%d]', $path, $index);
            $draft = new Draft(self::text(\is_array($item) ? $item['content'] ?? null : null), $itemPath, $budget);
            $draft->children = self::drafts(\is_array($item) ? $item['items'] ?? [] : [], $itemPath.'.items', $budget);
            $drafts[] = $draft;
        }

        return $drafts;
    }

    /**
     * The plain text of inline HTML: a line break made a space, the tags dropped, the entities decoded.
     */
    private static function text(mixed $html): string
    {
        if (!\is_string($html)) {
            return '';
        }

        return html_entity_decode(strip_tags((string) preg_replace('/<br\s*\/?>/i', ' ', $html)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }
}
