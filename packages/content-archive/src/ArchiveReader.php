<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Exception\InvalidArchive;
use Phil\ContentArchive\Internal\ArchiveLinks;
use Phil\ContentArchive\Internal\EntryNames;
use Phil\ContentArchive\Internal\ItemChecks;
use Phil\ContentArchive\Internal\Json;
use Phil\ContentArchive\Internal\JsonValues;
use Phil\ContentArchive\Internal\Manifest;
use Phil\ContentArchive\Internal\ManifestItem;
use Phil\ContentArchive\Internal\MarkdownFiles;
use Phil\ContentArchive\Internal\ZipFile;
use Phil\ContentArchive\Markdown\MarkdownWriter;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\TransferPackage;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Markup\Reader\MarkupReader;
use Phil\Ujo\Ujo;

/**
 * Reads an archive without trust: its limits before anything is uncompressed, then its manifest, then every file against
 * its size and SHA-256. A file missing, added or altered refuses the whole archive; an item its model refuses only gives
 * an issue. Nothing is written anywhere.
 *
 * The sums find an accident or a careless edit, not a forger, who would write the manifest again: who may import an
 * archive is for the application to decide.
 */
final readonly class ArchiveReader
{
    private Ujo $ujo;

    private MarkdownFiles $markdown;

    /**
     * @param MarkupReader|null $reader         what reads an edited Markdown file; the one of `phil/markup` by default,
     *                                          which takes raw HTML for text
     * @param bool              $allowLocalhost whether the source site may be on `localhost`, in development and in tests
     */
    public function __construct(
        private ContentModels $models = new ContentModels(),
        private Limits $limits = new Limits(),
        ?Ujo $ujo = null,
        ?MarkdownWriter $writer = null,
        ?MarkupReader $reader = null,
        private bool $allowLocalhost = false,
    ) {
        $this->ujo = $ujo ?? new Ujo();
        $this->markdown = new MarkdownFiles($models, $this->ujo, $writer ?? new MarkdownWriter(), $reader ?? new MarkdownReader());
    }

    /**
     * @param string $bytes the ZIP file
     *
     * @throws InvalidArchive
     */
    public function read(string $bytes, BodySource $source = BodySource::Document): ReadArchive
    {
        $files = new ZipFile($this->limits)->read($bytes);
        $values = new JsonValues($this->limits->jsonValues);
        $manifest = Manifest::decode($files[EntryNames::MANIFEST] ?? throw InvalidArchive::because('The archive has no manifest.'), $values, $this->allowLocalhost);
        unset($files[EntryNames::MANIFEST]);
        $edited = $this->verify($files, $manifest, $source);
        $items = [];
        $media = [];
        $sums = [];
        $linked = [];

        foreach ($manifest->items as $declared) {
            $item = $this->item($declared, $files, $values);
            $items[] = $item;

            if (null !== $declared->markdown) {
                $linked[$declared->markdown] = $item;
            }

            if (null !== $declared->media) {
                $bytes = $files[$declared->media] ?? throw InvalidArchive::because(\sprintf('The archive does not hold the file "%s".', $declared->media));
                $media[$sums[$declared->media] ??= hash('sha256', $bytes)] = $bytes;
                $linked[$declared->media] = $item;
            }
        }

        $links = new ArchiveLinks($manifest->origin, $linked);
        $issues = [];
        $read = [];

        foreach ($manifest->items as $position => $declared) {
            $item = $items[$position];

            if (null !== $declared->markdown && isset($edited[$declared->markdown])) {
                [$item, $told] = $this->markdown->has($item)
                    ? $this->markdown->read($item, $edited[$declared->markdown], $declared->markdown, $links)
                    : [$item, [new Issue($item->ref, IssueCode::InvalidBody, 'The Markdown file was edited, but the item holds no UJO document it could replace.', $this->models->for($item->ref->kind)->body)]];
                array_push($issues, ...$told);
            }

            $read[] = $item;
        }

        try {
            $package = new TransferPackage($manifest->origin, $manifest->exportedAt, $manifest->roots, $read, $media);
        } catch (InvalidTransfer $invalidTransfer) {
            throw InvalidArchive::because($invalidTransfer->getMessage(), $invalidTransfer);
        }

        return new ReadArchive($package, [...$issues, ...new ItemChecks($this->models, $this->ujo)->of($package)]);
    }

    /**
     * The files of the archive are those of the manifest, and unaltered but the Markdown ones a person may edit.
     *
     * @param array<string, string> $files
     *
     * @return array<string, string> the edited files
     */
    private function verify(array $files, Manifest $manifest, BodySource $source): array
    {
        if ([] !== array_diff_key($files, $manifest->files)) {
            throw InvalidArchive::because('The archive holds a file its manifest does not name.');
        }

        $edited = [];

        foreach ($manifest->files as $path => $declared) {
            $bytes = $files[$path] ?? throw InvalidArchive::because(\sprintf('The archive does not hold the file "%s".', $path));

            if (\strlen($bytes) === $declared['size'] && hash_equals($declared['sha256'], hash('sha256', $bytes))) {
                continue;
            }

            if (BodySource::EditedMarkdown !== $source || !str_ends_with($path, '.md')) {
                throw InvalidArchive::because(\sprintf('The file "%s" does not match its size and SHA-256.', $path));
            }

            $edited[$path] = $bytes;
        }

        return $edited;
    }

    /**
     * @param array<string, string> $files
     */
    private function item(ManifestItem $declared, array $files, JsonValues $values): Item
    {
        $data = Json::decode($files[$declared->data] ?? throw InvalidArchive::because(\sprintf('The archive does not hold the file "%s".', $declared->data)), \sprintf('The file "%s"', $declared->data), $values);

        if ($declared->ref->kind !== ($data['kind'] ?? null) || $declared->ref->id !== ($data['id'] ?? null)) {
            throw InvalidArchive::because(\sprintf('The file "%s" is not that of the item "%s".', $declared->data, $declared->ref->key()));
        }

        if (null !== $declared->markdown && !isset($files[$declared->markdown])) {
            throw InvalidArchive::because(\sprintf('The archive does not hold the file "%s".', $declared->markdown));
        }

        try {
            return new Item($declared->ref, Json::map($data['fields'] ?? null, 'The list of fields'), $declared->references, $declared->url, $declared->file);
        } catch (InvalidTransfer $invalidTransfer) {
            throw InvalidArchive::because($invalidTransfer->getMessage(), $invalidTransfer);
        }
    }
}
