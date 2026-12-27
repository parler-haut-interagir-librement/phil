<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\Issue;
use Phil\ContentArchive\IssueCode;
use Phil\ContentArchive\Markdown\MarkdownText;
use Phil\ContentArchive\Markdown\MarkdownWriter;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\Markup\Exception\MarkupException;
use Phil\Markup\Reader\MarkupReader;
use Phil\Ujo\Document;
use Phil\Ujo\Exception\UjoException;
use Phil\Ujo\Ujo;

/**
 * The Markdown file of an item: its fields as a front matter, and its document. Read again, a part nobody edited keeps
 * the value of the fields, which lost nothing.
 *
 * @internal
 */
final readonly class MarkdownFiles
{
    /** The key of the front matter that tells a reader which item it is; the archive itself reads the manifest. */
    private const string ABOUT = 'archive';

    public function __construct(
        private ContentModels $models,
        private Ujo $ujo,
        private MarkdownWriter $writer,
        private MarkupReader $reader,
    ) {
    }

    /**
     * Whether an item gets a Markdown file: its body is a document, an empty one included.
     */
    public function has(Item $item): bool
    {
        $body = $this->models->for($item->ref->kind)->body;

        if (null === $body || !\array_key_exists($body, $item->fields)) {
            return false;
        }

        try {
            Body::read($item->fields[$body], $this->ujo);
        } catch (UjoException) {
            return false;
        }

        return true;
    }

    public function write(Item $item, ArchiveLinks $links): MarkdownText
    {
        $text = $this->body($item, $links);

        return new MarkdownText("---\n".$this->frontMatter($item)."---\n\n".$text->text, $text->simplified);
    }

    /**
     * The item as the edited file says it, and what to tell about it.
     *
     * @param string $path the name of the file
     *
     * @return array{Item, list<Issue>}
     */
    public function read(Item $item, string $file, string $path, ArchiveLinks $links): array
    {
        $parts = mb_check_encoding($file, 'UTF-8') ? FrontMatter::split($file) : null;

        if (null === $parts) {
            return [$item, [new Issue($item->ref, IssueCode::InvalidFrontMatter, 'The Markdown file is not UTF-8, or does not start with a front matter between two lines of "---".')]];
        }

        [$yaml, $text] = $parts;
        $fields = $yaml === $this->frontMatter($item) ? $item->fields : $this->fields($item, $yaml);

        if (\is_string($fields)) {
            return [$item, [new Issue($item->ref, IssueCode::InvalidFrontMatter, $fields)]];
        }

        $issues = [new Issue($item->ref, IssueCode::ReadFromMarkdown, 'The item is read from its Markdown file, which was edited.')];
        $references = $item->references;
        $body = (string) $this->models->for($item->ref->kind)->body;

        // Many editors add or remove the last line feed of a file they save.
        if (rtrim($text) === rtrim($this->body($item, $links)->text)) {
            $fields[$body] = $item->fields[$body] ?? null;
        } else {
            try {
                $linked = new LinkedItems($links, $path);
                // A blank line first, or a text that starts with a line of "---" would lose it as a front matter.
                $document = $linked->rewrite($this->reader->read("\n".$text)->document);
                $fields[$body] = Body::write($document, $item->fields[$body] ?? null);
            } catch (MarkupException|UjoException $exception) {
                return [$item, [new Issue($item->ref, IssueCode::InvalidBody, $exception->getMessage(), $body)]];
            }

            $references = [...$references, ...$linked->references()];

            foreach ($linked->unresolved() as $address) {
                $issues[] = new Issue($item->ref, IssueCode::UnresolvedLink, \sprintf('The link to "%s" points to no item of the archive with an address.', $address), $address);
            }

            foreach ($this->lost($item, $links) as $issue) {
                $issues[] = $issue;
            }
        }

        try {
            return [new Item($item->ref, $fields, self::others($references, $item->ref), $item->url, $item->file), $issues];
        } catch (InvalidTransfer $invalidTransfer) {
            return [$item, [new Issue($item->ref, IssueCode::InvalidFrontMatter, $invalidTransfer->getMessage())]];
        }
    }

    /**
     * What the edited text no longer holds of the document it replaces.
     *
     * @return list<Issue>
     */
    private function lost(Item $item, ArchiveLinks $links): array
    {
        $simplified = $this->body($item, $links)->simplified;

        return [] === $simplified ? [] : [self::simplified($item->ref, $simplified)];
    }

    /**
     * @param list<string> $simplified
     */
    public static function simplified(ItemRef $ref, array $simplified): Issue
    {
        $parts = implode(', ', $simplified);

        return new Issue($ref, IssueCode::Simplified, 'The Markdown file simplifies: '.$parts.'.', $parts);
    }

    private function body(Item $item, ArchiveLinks $links): MarkdownText
    {
        $document = Body::read($item->fields[(string) $this->models->for($item->ref->kind)->body] ?? null, $this->ujo);

        return $document instanceof Document ? $this->writer->write($document, $links->toFile(...)) : new MarkdownText('');
    }

    private function frontMatter(Item $item): string
    {
        $about = array_filter(['kind' => $item->ref->kind, 'id' => $item->ref->id, 'url' => $item->url], \is_string(...));
        $fields = $item->fields;
        unset($fields[(string) $this->models->for($item->ref->kind)->body]);

        return FrontMatter::write([...\array_key_exists(self::ABOUT, $fields) ? [] : [self::ABOUT => $about], ...$fields]);
    }

    /**
     * @return array<array-key, mixed>|string the fields without the body, or the reason they cannot be read
     */
    private function fields(Item $item, string $yaml): array|string
    {
        $fields = FrontMatter::read($yaml);
        $body = (string) $this->models->for($item->ref->kind)->body;

        if (\is_array($fields)) {
            if (\array_key_exists($body, $fields)) {
                return \sprintf('The field "%s" is the text under the front matter.', $body);
            }

            if (!\array_key_exists(self::ABOUT, $item->fields)) {
                unset($fields[self::ABOUT]);
            }
        }

        return $fields;
    }

    /**
     * @param list<ItemRef> $references
     *
     * @return list<ItemRef>
     */
    private static function others(array $references, ItemRef $self): array
    {
        return array_values(array_filter($references, static fn (ItemRef $ref): bool => !$ref->equals($self)));
    }
}
