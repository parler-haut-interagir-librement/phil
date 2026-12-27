<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Exception\InvalidArchive;
use Phil\ContentArchive\Internal\ArchiveLinks;
use Phil\ContentArchive\Internal\EntryNames;
use Phil\ContentArchive\Internal\IndexFile;
use Phil\ContentArchive\Internal\ItemChecks;
use Phil\ContentArchive\Internal\Json;
use Phil\ContentArchive\Internal\Manifest;
use Phil\ContentArchive\Internal\ManifestItem;
use Phil\ContentArchive\Internal\MarkdownFiles;
use Phil\ContentArchive\Internal\ZipFile;
use Phil\ContentArchive\Markdown\MarkdownWriter;
use Phil\ContentTransfer\TransferPackage;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Ujo\Ujo;

/**
 * Writes a package of phil/content-transfer as a ZIP archive:
 *
 * - `manifest.json`: the format and its version, the source site, the items, and the size and SHA-256 of every file;
 * - `index.md`: the contents under their parents, for a person;
 * - `content/<kind>/<title>-<hash>.json`: the fields of an item, its UJO document included, exactly as given;
 * - `content/<kind>/<title>-<hash>.md`: the same content as Markdown with a YAML front matter, for a person to read or
 *   edit, its links to the other items of the archive made links to their files;
 * - `media/<name>-<hash>.<extension>`: the media files, each once.
 *
 * An item its model refuses is written all the same, and told in the issues: an export keeps everything it was given.
 * The same package gives the same archive.
 */
final readonly class ArchiveWriter
{
    private Ujo $ujo;

    private MarkdownFiles $markdown;

    public function __construct(
        private ContentModels $models = new ContentModels(),
        private Limits $limits = new Limits(),
        ?Ujo $ujo = null,
        ?MarkdownWriter $writer = null,
    ) {
        $this->ujo = $ujo ?? new Ujo();
        $this->markdown = new MarkdownFiles($models, $this->ujo, $writer ?? new MarkdownWriter(), new MarkdownReader());
    }

    /**
     * @throws InvalidArchive when the archive would be over its limits, or cannot be written
     */
    public function write(TransferPackage $package): ArchiveExport
    {
        $names = new EntryNames($this->models);
        $files = [];
        $items = [];
        $linked = [];
        $markdown = [];

        foreach ($package->items() as $item) {
            $name = $names->item($item);
            $text = $this->markdown->has($item) ? $name.'.md' : null;
            $media = null === $item->file ? null : EntryNames::media($item->file);
            $bytes = $package->bytesOf($item);

            if (isset($files[$name.'.json'])) {
                throw InvalidArchive::because(\sprintf('Two items have the same file "%s.json".', $name));
            }

            $files[$name.'.json'] = Json::encode(['kind' => $item->ref->kind, 'id' => $item->ref->id, 'fields' => (object) $item->fields]);

            if (null !== $media && null !== $bytes) {
                if (($files[$media] ?? $bytes) !== $bytes) {
                    throw InvalidArchive::because(\sprintf('Two media files have the same name "%s".', $media));
                }

                $files[$media] = $bytes;
            }

            if (null !== $text) {
                $markdown[$item->ref->key()] = $text;
                $linked[$text] = $item;
            }

            // After the text, as the reader does: the address of an item with both is that of its media.
            if (null !== $media) {
                $linked[$media] = $item;
            }

            $items[] = new ManifestItem($item->ref, $item->url, $item->references, $name.'.json', $text, $item->file, $media);
        }

        $links = new ArchiveLinks($package->origin, $linked);
        $issues = new ItemChecks($this->models, $this->ujo)->of($package);

        foreach ($package->items() as $item) {
            $path = $markdown[$item->ref->key()] ?? null;

            if (null !== $path) {
                $text = $this->markdown->write($item, $links);
                $files[$path] = $text->text;

                if ([] !== $text->simplified) {
                    $issues[] = MarkdownFiles::simplified($item->ref, $text->simplified);
                }
            }
        }

        $files[EntryNames::INDEX] = new IndexFile($this->models, $package, $markdown)->write();
        ksort($files, \SORT_STRING);
        $manifest = new Manifest($package->origin, $package->exportedAt, $package->roots, $items, array_map(
            static fn (string $bytes): array => ['size' => \strlen($bytes), 'sha256' => hash('sha256', $bytes)],
            $files,
        ));

        return new ArchiveExport(
            new ZipFile($this->limits)->write([EntryNames::MANIFEST => $manifest->encode(), ...$files], $package->exportedAt->getTimestamp()),
            $issues,
        );
    }
}
