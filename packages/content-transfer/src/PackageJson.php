<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use DateTimeImmutable;
use JsonException;
use Phil\ContentTransfer\Exception\InvalidPackage;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use SodiumException;
use stdClass;

/**
 * A package as one JSON document, the file one site writes and another reads, or the body of an answer of the source
 * site's API: format `phil-content-transfer`, version 1, the media files' bytes in base 64.
 *
 * Reading never trusts the document: 64 MiB at most by default, nested 21 deep at most, every part checked as the
 * package and its items check what the application gives them. Anything else is an `InvalidPackage`.
 */
final class PackageJson
{
    public const string FORMAT = 'phil-content-transfer';

    public const int MAX_BYTES = 64 * 1024 * 1024;

    /**
     * The document's nesting as PHP counts it: the package, its items, an item, its fields, the 16 lists or maps of a
     * field's value, and the value within.
     */
    public const int MAX_DEPTH = 5 + Item::MAX_FIELD_DEPTH;

    private function __construct()
    {
    }

    /**
     * An item reference is written as its public properties, `{"kind": …, "id": …}`.
     *
     * @param int $maxBytes the largest document written, 64 MiB by default: one larger would be refused by its reader
     *
     * @throws InvalidTransfer when the document is larger
     */
    public static function encode(TransferPackage $package, int $maxBytes = self::MAX_BYTES): string
    {
        $items = [];

        foreach ($package->items() as $item) {
            $items[] = array_filter([
                'kind' => $item->ref->kind,
                'id' => $item->ref->id,
                'url' => $item->url,
                'fields' => (object) $item->fields,
                'references' => $item->references,
                'file' => null === $item->file ? null : [
                    'name' => $item->file->name,
                    'mediaType' => $item->file->mediaType,
                    'size' => $item->file->size,
                    'sha256' => $item->file->sha256,
                ],
            ], static fn (mixed $value): bool => null !== $value);
        }

        $media = new stdClass();

        foreach ($package->media() as $sha256 => $bytes) {
            $media->{$sha256} = sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_ORIGINAL);
        }

        $json = json_encode([
            'format' => self::FORMAT,
            'version' => TransferPackage::FORMAT_VERSION,
            'origin' => ['id' => $package->origin->id, 'bases' => $package->origin->bases],
            'exportedAt' => $package->exportedAt->format(\DATE_ATOM),
            'roots' => $package->roots,
            'items' => $items,
            'media' => $media,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);

        if (\strlen($json) > $maxBytes) {
            throw InvalidTransfer::because(\sprintf('A package is %d bytes at most.', $maxBytes));
        }

        return $json;
    }

    /**
     * @param bool $allowLocalhost whether the source site's base addresses may be on `localhost`, in development and
     *                             in tests
     * @param int  $maxBytes       the largest document read, 64 MiB by default
     */
    public static function decode(string $json, bool $allowLocalhost = false, int $maxBytes = self::MAX_BYTES): TransferPackage
    {
        if (\strlen($json) > $maxBytes) {
            throw InvalidPackage::because(\sprintf('A package is %d bytes at most.', $maxBytes));
        }

        try {
            $data = json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidPackage::because('The package is not JSON, or nests deeper than '.self::MAX_DEPTH.' levels.', $jsonException);
        }

        $data = self::map($data, 'The package');

        if (self::FORMAT !== ($data['format'] ?? null)) {
            throw InvalidPackage::because('The document is not a package of phil/content-transfer.');
        }

        if (TransferPackage::FORMAT_VERSION !== ($data['version'] ?? null)) {
            throw InvalidPackage::because(\sprintf('The package is not of version %d, the one this library reads.', TransferPackage::FORMAT_VERSION));
        }

        try {
            $origin = self::map($data['origin'] ?? null, 'The origin');
            $items = [];

            foreach (self::list($data['items'] ?? null, 'The items') as $item) {
                $items[] = self::readItem(self::map($item, 'An item'));
            }

            $media = [];

            foreach (self::map($data['media'] ?? [], 'The media') as $sha256 => $encoded) {
                try {
                    $media[$sha256] = sodium_base642bin(self::string($encoded, 'The bytes of a media file'), \SODIUM_BASE64_VARIANT_ORIGINAL);
                } catch (SodiumException $exception) {
                    throw InvalidPackage::because('The bytes of a media file are not in base 64.', $exception);
                }
            }

            return new TransferPackage(
                new Origin(self::string($origin['id'] ?? null, 'The identifier of the origin'), array_map(
                    static fn (mixed $base): string => self::string($base, 'A base address'),
                    self::list($origin['bases'] ?? null, 'The base addresses'),
                ), $allowLocalhost),
                self::date($data['exportedAt'] ?? null),
                array_map(self::readRef(...), self::list($data['roots'] ?? null, 'The roots')),
                $items,
                $media,
            );
        } catch (InvalidTransfer $invalidTransfer) {
            throw InvalidPackage::because($invalidTransfer->getMessage(), $invalidTransfer);
        }
    }

    /**
     * @param array<array-key, mixed> $item
     */
    private static function readItem(array $item): Item
    {
        $file = null;

        if (isset($item['file'])) {
            $declared = self::map($item['file'], 'A media file');
            $size = $declared['size'] ?? null;

            if (!\is_int($size)) {
                throw InvalidPackage::because('The size of a media file is an integer.');
            }

            $file = new MediaFile(
                self::string($declared['name'] ?? null, 'The name of a media file'),
                self::string($declared['mediaType'] ?? null, 'The media type of a media file'),
                $size,
                self::string($declared['sha256'] ?? null, 'The SHA-256 of a media file'),
            );
        }

        return new Item(
            self::readRef($item),
            self::map($item['fields'] ?? [], 'The fields of an item'),
            array_map(self::readRef(...), self::list($item['references'] ?? [], 'The references of an item')),
            isset($item['url']) ? self::string($item['url'], 'The address of an item') : null,
            $file,
        );
    }

    private static function readRef(mixed $ref): ItemRef
    {
        $ref = self::map($ref, 'An item');

        return new ItemRef(self::string($ref['kind'] ?? null, 'The kind of an item'), self::string($ref['id'] ?? null, 'The identifier of an item'));
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        $text = self::string($value, 'The moment of the export');
        $date = DateTimeImmutable::createFromFormat(\DATE_ATOM, $text);

        if (false === $date || $date->format(\DATE_ATOM) !== $text) {
            throw InvalidPackage::because('The moment of the export is an RFC 3339 date and time, with seconds and an offset.');
        }

        return $date;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function map(mixed $value, string $what): array
    {
        if (!\is_array($value)) {
            throw InvalidPackage::because($what.' is a JSON object.');
        }

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value, string $what): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            throw InvalidPackage::because($what.' are a JSON array.');
        }

        return $value;
    }

    private static function string(mixed $value, string $what): string
    {
        if (!\is_string($value)) {
            throw InvalidPackage::because($what.' is a string.');
        }

        return $value;
    }
}
