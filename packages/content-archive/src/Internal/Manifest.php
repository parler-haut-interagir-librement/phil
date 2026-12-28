<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use DateTimeImmutable;
use Phil\ContentArchive\Exception\InvalidArchive;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\TransferPackage;

/**
 * The first file of an archive: its format and version, the site it comes from, its items, and the size and SHA-256 of
 * every other file.
 *
 * @internal
 */
final readonly class Manifest
{
    public const string FORMAT = 'phil-content-archive';

    public const int VERSION = 1;

    /**
     * @param list<ItemRef>                                   $roots
     * @param list<ManifestItem>                              $items
     * @param array<string, array{size: int, sha256: string}> $files by name
     */
    public function __construct(
        public Origin $origin,
        public DateTimeImmutable $exportedAt,
        public array $roots,
        public array $items,
        public array $files,
    ) {
    }

    public function encode(): string
    {
        $items = [];

        foreach ($this->items as $item) {
            $items[] = array_filter([
                'kind' => $item->ref->kind,
                'id' => $item->ref->id,
                'url' => $item->url,
                'references' => array_map($this->ref(...), $item->references),
                'data' => $item->data,
                'markdown' => $item->markdown,
                'file' => null === $item->file ? null : [
                    'name' => $item->file->name,
                    'mediaType' => $item->file->mediaType,
                    'size' => $item->file->size,
                    'sha256' => $item->file->sha256,
                    'path' => $item->media,
                ],
            ], static fn (mixed $value): bool => null !== $value);
        }

        $files = [];

        foreach ($this->files as $path => $file) {
            $files[] = ['path' => $path, ...$file];
        }

        return Json::encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'origin' => ['id' => $this->origin->id, 'bases' => $this->origin->bases],
            'exportedAt' => $this->exportedAt->format(\DATE_ATOM),
            'roots' => array_map($this->ref(...), $this->roots),
            'items' => $items,
            'files' => $files,
        ]);
    }

    public static function decode(string $json, JsonValues $values, bool $allowLocalhost): self
    {
        $data = Json::decode($json, 'The manifest', $values);

        if (self::FORMAT !== ($data['format'] ?? null)) {
            throw InvalidArchive::because('The manifest is not that of an archive of phil/content-archive.');
        }

        if (self::VERSION !== ($data['version'] ?? null)) {
            throw InvalidArchive::because(\sprintf('The archive is not of version %d, the one this library reads.', self::VERSION));
        }

        $origin = Json::map($data['origin'] ?? null, 'The origin');

        try {
            return new self(
                new Origin(
                    Json::string($origin['id'] ?? null, 'The identifier of the origin'),
                    array_map(static fn (mixed $base): string => Json::string($base, 'A base address'), Json::list($origin['bases'] ?? null, 'The list of base addresses')),
                    $allowLocalhost,
                ),
                self::date($data['exportedAt'] ?? null),
                array_map(self::readRef(...), Json::list($data['roots'] ?? null, 'The list of roots')),
                self::readItems(Json::list($data['items'] ?? null, 'The list of items')),
                self::readFiles(Json::list($data['files'] ?? null, 'The list of files')),
            );
        } catch (InvalidTransfer $invalidTransfer) {
            throw InvalidArchive::because($invalidTransfer->getMessage(), $invalidTransfer);
        }
    }

    /**
     * @return array{kind: string, id: string}
     */
    private function ref(ItemRef $ref): array
    {
        return ['kind' => $ref->kind, 'id' => $ref->id];
    }

    private static function readRef(mixed $ref): ItemRef
    {
        $ref = Json::map($ref, 'An item');

        return new ItemRef(Json::string($ref['kind'] ?? null, 'The kind of an item'), Json::string($ref['id'] ?? null, 'The identifier of an item'));
    }

    /**
     * Items may share a media file, never what holds their content.
     *
     * @param list<mixed> $list
     *
     * @return list<ManifestItem>
     */
    private static function readItems(array $list): array
    {
        if (\count($list) > TransferPackage::MAX_ITEMS) {
            throw InvalidArchive::because(\sprintf('The manifest names more than %d items.', TransferPackage::MAX_ITEMS));
        }

        $items = [];
        $files = [];

        foreach ($list as $value) {
            $item = self::readItem($value);
            $key = $item->ref->key();

            if (isset($items[$key])) {
                throw InvalidArchive::because(\sprintf('The manifest names the item "%s" twice.', $key));
            }

            $items[$key] = $item;

            foreach (array_filter([$item->data, $item->markdown], \is_string(...)) as $path) {
                if (isset($files[$path])) {
                    throw InvalidArchive::because(\sprintf('The manifest gives the file "%s" to two items.', $path));
                }

                $files[$path] = $path;
            }
        }

        return array_values($items);
    }

    private static function readItem(mixed $item): ManifestItem
    {
        $item = Json::map($item, 'An item');
        $file = isset($item['file']) ? Json::map($item['file'], 'A media file') : null;

        return new ManifestItem(
            self::readRef($item),
            isset($item['url']) ? Json::string($item['url'], 'The address of an item') : null,
            array_map(self::readRef(...), Json::list($item['references'] ?? [], 'The list of references')),
            Json::string($item['data'] ?? null, 'The name of the file of an item'),
            isset($item['markdown']) ? Json::string($item['markdown'], 'The name of a Markdown file') : null,
            null === $file ? null : new MediaFile(
                Json::string($file['name'] ?? null, 'The name of a media file'),
                Json::string($file['mediaType'] ?? null, 'The media type of a media file'),
                Json::size($file['size'] ?? null, 'The size of a media file'),
                Json::string($file['sha256'] ?? null, 'The SHA-256 of a media file'),
            ),
            null === $file ? null : Json::string($file['path'] ?? null, 'The path of a media file'),
        );
    }

    /**
     * @param list<mixed> $list
     *
     * @return array<string, array{size: int, sha256: string}>
     */
    private static function readFiles(array $list): array
    {
        $files = [];

        foreach ($list as $file) {
            $file = Json::map($file, 'A file');
            $path = Json::string($file['path'] ?? null, 'The path of a file');

            if (EntryNames::INDEX !== $path && 1 !== preg_match(EntryNames::PATTERN, $path)) {
                throw InvalidArchive::because('The manifest names a file an archive does not hold.');
            }

            if (isset($files[$path])) {
                throw InvalidArchive::because(\sprintf('The manifest names the file "%s" twice.', $path));
            }

            $files[$path] = ['size' => Json::size($file['size'] ?? null, 'The size of a file'), 'sha256' => Json::string($file['sha256'] ?? null, 'The SHA-256 of a file')];
        }

        return $files;
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        $text = Json::string($value, 'The moment of the export');
        $date = DateTimeImmutable::createFromFormat(\DATE_ATOM, $text);

        if (false === $date || $date->format(\DATE_ATOM) !== $text) {
            throw InvalidArchive::because('The moment of the export is not an RFC 3339 date and time, with seconds and an offset.');
        }

        return $date;
    }
}
