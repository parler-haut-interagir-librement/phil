<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentArchive\ContentModels;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\MediaFile;

/**
 * The names of the files of an archive: readable, in ASCII, and unique by the identifier of the item or the bytes of the
 * media file, so that a name never depends on another item.
 *
 * @internal
 */
final readonly class EntryNames
{
    public const string MANIFEST = 'manifest.json';

    public const string INDEX = 'index.md';

    /** The files an archive holds beside its manifest and its index. */
    public const string PATTERN = '~^(?:content/[a-z][a-z0-9_-]{0,31}/[a-z0-9-]{1,96}\.(?:json|md)|media/[a-z0-9-]{1,96}(?:\.[a-z0-9]{1,8})?)$~D';

    /** The 128 bits of a hash in a name: nobody makes two items or two media files that share them. */
    private const int HASH = 32;

    public function __construct(
        private ContentModels $models,
    ) {
    }

    /**
     * The name of an item's files, without their extension.
     */
    public function item(Item $item): string
    {
        $slug = self::slug($this->models->for($item->ref->kind)->titleOf($item->fields));

        return 'content/'.$item->ref->kind.'/'.('' === $slug ? '' : $slug.'-').substr(hash('sha256', $item->ref->key()), 0, self::HASH);
    }

    public static function media(MediaFile $file): string
    {
        $extension = strtolower(pathinfo($file->name, \PATHINFO_EXTENSION));
        $slug = self::slug(pathinfo($file->name, \PATHINFO_FILENAME));

        return 'media/'.('' === $slug ? '' : $slug.'-').substr($file->sha256, 0, self::HASH).(ctype_alnum($extension) && \strlen($extension) <= 8 ? '.'.$extension : '');
    }

    private static function slug(string $text): string
    {
        $ascii = preg_replace('/&([a-z]{1,2})(?:acute|caron|cedil|circ|grave|lig|orn|ring|slash|th|tilde|uml);/i', '$1', htmlentities(strtr($text, ['ß' => 'ss', 'ẞ' => 'SS']), \ENT_QUOTES, 'UTF-8')) ?? '';
        $ascii = html_entity_decode($ascii, \ENT_QUOTES, 'UTF-8');

        return trim(substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)) ?? '', '-'), 0, 60), '-');
    }
}
