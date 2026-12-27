<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\Ujo\Block;
use Phil\Ujo\Document;

/**
 * The links of a document read from a Markdown file, from the files of the archive to the addresses of their items.
 *
 * @internal
 */
final class LinkedItems
{
    /**
     * @var array<string, ItemRef>
     */
    private array $references = [];

    /**
     * @var array<string, true>
     */
    private array $unresolved = [];

    public function __construct(
        private readonly ArchiveLinks $links,
        private readonly string $path,
    ) {
    }

    public function rewrite(Document $document): Document
    {
        return $document->withBlocks(array_map($this->block(...), $document->blocks));
    }

    /**
     * @return list<ItemRef>
     */
    public function references(): array
    {
        return array_values($this->references);
    }

    /**
     * @return list<string>
     */
    public function unresolved(): array
    {
        return array_map(strval(...), array_keys($this->unresolved));
    }

    private function block(Block $block): Block
    {
        // The text of a code block is not HTML, whatever it shows.
        return 'code' === $block->type ? $block : $block->withData($this->values($block->data));
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private function values(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = match (true) {
                $value instanceof Block => $this->block($value),
                \is_array($value) => $this->values($value),
                \is_string($value) => 'url' === $key ? $this->address($value) : $this->html($value),
                default => $value,
            };
        }

        return $values;
    }

    private function html(string $html): string
    {
        return preg_replace_callback('/(<a\b[^>]*?\shref=")([^"]*)(")/i', function (array $match): string {
            $url = html_entity_decode($match[2], \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            $address = $this->address($url);

            return $address === $url ? $match[0] : $match[1].htmlspecialchars($address, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8').$match[3];
        }, $html) ?? $html;
    }

    private function address(string $url): string
    {
        if (!ArchiveLinks::isFile($url)) {
            return $url;
        }

        $item = $this->links->itemAt($url, $this->path);

        if (!$item instanceof Item || null === $item->url) {
            $this->unresolved[$url] = true;

            return $url;
        }

        $this->references[$item->ref->key()] = $item->ref;

        return $item->url.substr($url, strcspn($url, '?#'));
    }
}
