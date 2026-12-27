<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\ContentTree;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\TransferPackage;

/**
 * The index of an archive for a person who opens it: the contents under their parents, each linked to its Markdown file.
 * The library never reads it.
 *
 * @internal
 */
final readonly class IndexFile
{
    private const int MAX_DEPTH = 20;

    /**
     * @param array<string, string> $markdown the name of the Markdown file of each item, by key
     */
    public function __construct(
        private ContentModels $models,
        private TransferPackage $package,
        private array $markdown,
    ) {
    }

    public function write(): string
    {
        $tree = ContentTree::of($this->package, $this->models);

        return '# '.InlineWriter::escape($this->package->origin->id).' — '.$this->package->exportedAt->format('Y-m-d')."\n\n"
            .implode("\n", $this->lines($tree, $tree->roots, 0))."\n";
    }

    /**
     * An item without a Markdown file is named only when it holds one that has some.
     *
     * @param list<ItemRef> $refs
     *
     * @return list<string>
     */
    private function lines(ContentTree $tree, array $refs, int $depth): array
    {
        $lines = [];

        foreach ($refs as $ref) {
            $below = $this->lines($tree, $tree->childrenOf($ref), $depth + 1);
            $path = $this->markdown[$ref->key()] ?? null;

            if (null === $path && [] === $below) {
                continue;
            }

            $item = $this->package->item($ref);
            $title = $item instanceof Item ? $this->models->for($ref->kind)->titleOf($item->fields) : '';
            $label = InlineWriter::escape('' === $title ? $ref->key() : $title);
            $lines[] = str_repeat('  ', min($depth, self::MAX_DEPTH)).'- '.(null === $path ? $label : '['.$label.']('.$path.')');

            foreach ($below as $line) {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
