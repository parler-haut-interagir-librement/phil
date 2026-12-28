<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Integration\EditLock;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;

/**
 * Where a block saved by its holder goes in the content of a page: in place of its copy, wherever it is nested; after
 * the block named, in whichever list holds it; first in its list when no block is named. A block removed leaves the list
 * that held it, at any depth.
 */
final class BlockPlacement
{
    public const string ROOT = 'root';

    private function __construct()
    {
    }

    /**
     * @throws InvalidWiki when the block named to come before is nowhere in the content, or a new block is put first
     *                     in a list the content does not have
     */
    public static function put(Document $document, Block $block, string $list, ?string $after): Document
    {
        if ($document->find($block->id) instanceof Block) {
            return self::apply($document, static fn (array $values): array => array_map(static fn (mixed $value): mixed => $value instanceof Block && $value->id === $block->id ? $block : $value, $values));
        }

        if (null === $after) {
            return self::ROOT === $list ? $document->withBlocks([$block, ...$document->blocks]) : self::putFirst($document, $block, $list);
        }

        if (!$document->find($after) instanceof Block) {
            throw InvalidWiki::because(\sprintf('The block "%s" a new block comes after is not in the page.', $after));
        }

        return self::apply($document, static function (array $values) use ($block, $after): array {
            if (!array_is_list($values)) {
                return $values;
            }

            foreach ($values as $index => $value) {
                if ($value instanceof Block && $value->id === $after) {
                    array_splice($values, $index + 1, 0, [$block]);

                    break;
                }
            }

            return $values;
        });
    }

    public static function remove(Document $document, string $blockId): Document
    {
        return self::apply($document, static fn (array $values): array => array_is_list($values)
            ? array_values(array_filter($values, static fn (mixed $value): bool => !$value instanceof Block || $value->id !== $blockId))
            : $values);
    }

    /**
     * @param callable(array<array-key, mixed>): array<array-key, mixed> $change
     */
    private static function apply(Document $document, callable $change): Document
    {
        /** @var list<Block> $blocks */
        $blocks = self::each($document->blocks, $change);

        return $document->withBlocks($blocks);
    }

    /**
     * Applies the change to every array of the content, the deepest first.
     *
     * @param array<array-key, mixed>                                    $values
     * @param callable(array<array-key, mixed>): array<array-key, mixed> $change
     *
     * @return array<array-key, mixed>
     */
    private static function each(array $values, callable $change): array
    {
        foreach ($values as $key => $value) {
            if ($value instanceof Block) {
                $values[$key] = new Block($value->id, $value->type, self::each($value->data, $change), $value->tunes);
            } elseif (\is_array($value)) {
                $values[$key] = self::each($value, $change);
            }
        }

        return $change($values);
    }

    /**
     * Puts a new block first in a nested list, named as the block editor names it: `id` for the blocks a block holds,
     * `id:n` for those of its column `n`.
     */
    private static function putFirst(Document $document, Block $block, string $list): Document
    {
        $parts = explode(':', $list, 2);
        $column = $parts[1] ?? null;
        $container = $document->find($parts[0]);

        if (!$container instanceof Block) {
            throw self::noList($list);
        }

        $data = $container->data;
        $columns = $data['cols'] ?? null;

        if (null === $column && \is_array($data['blocks'] ?? null)) {
            array_unshift($data['blocks'], $block);
        } elseif (null !== $column && \is_array($columns) && \is_array($columns[$column] ?? null)) {
            $blocks = $columns[$column]['blocks'] ?? [];
            $columns[$column]['blocks'] = [$block, ...\is_array($blocks) ? $blocks : []];
            $data['cols'] = $columns;
        } else {
            throw self::noList($list);
        }

        return self::put($document, $container->withData($data), self::ROOT, null);
    }

    private static function noList(string $list): InvalidWiki
    {
        return InvalidWiki::because(\sprintf('The page has no list "%s" to put a new block in.', $list));
    }
}
