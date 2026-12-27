<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\FieldRule;
use Phil\ContentArchive\FieldType;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\TransferPackage;

/**
 * A page of the source site with its parent, its picture, its author and a page it links.
 */
final class Samples
{
    public const string PICTURE = "\x89PNG picture";

    private function __construct()
    {
    }

    public static function ref(string $key): ItemRef
    {
        return ItemRef::fromKey($key);
    }

    /**
     * @return array<string, mixed> a UJO document of one paragraph for each text
     */
    public static function document(string ...$paragraphs): array
    {
        $blocks = [];

        foreach (array_values($paragraphs) as $position => $text) {
            $blocks[] = self::paragraph($text, 'p'.$position);
        }

        return ['time' => 1_766_500_000_000, 'blocks' => $blocks, 'version' => '2.31.0'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function paragraph(string $text, string $id = 'p0'): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'data' => ['text' => $text]];
    }

    public static function models(): ContentModels
    {
        return new ContentModels(
            new ContentModel('page', parent: 'parent', rules: [
                new FieldRule('title', required: true, maxLength: 200),
                new FieldRule('publishedAt', FieldType::DateTime),
            ], bookkeeping: ['views']),
            new ContentModel('author', title: 'name', body: null),
        );
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function page(string $id = '42', array $fields = [], ?string $url = 'https://a.example/rules'): Item
    {
        return new Item(self::ref('page:'.$id), $fields + [
            'title' => 'Les règles',
            'body' => self::document('Lire <a href="https://a.example/combat?x=1#top">le combat</a>.'),
            'publishedAt' => '2026-12-23T09:30:00-05:00',
            'views' => 12,
        ], [self::ref('author:ana'), self::ref('page:43')], $url);
    }

    public static function combat(): Item
    {
        return new Item(self::ref('page:43'), [
            'title' => 'Le combat',
            'parent' => '42',
            'body' => self::document('Voir <a href="https://a.example/media/plan.png">le plan</a>.'),
        ], [self::ref('media:plan')], 'https://a.example/combat');
    }

    public static function picture(): Item
    {
        return new Item(self::ref('media:plan'), ['title' => 'Plan', 'weight' => 1.0], [], 'https://a.example/media/plan.png', MediaFile::of('Plan été.PNG', 'image/png', self::PICTURE));
    }

    public static function author(): Item
    {
        return new Item(self::ref('author:ana'), ['name' => 'Ana', 'handle' => 'ana']);
    }

    /**
     * @param list<Item> $items the first one is the root
     */
    public static function package(array $items = []): TransferPackage
    {
        $items = [] === $items ? [self::page(), self::combat(), self::picture(), self::author()] : $items;
        $media = [];

        foreach ($items as $item) {
            if ($item->file instanceof MediaFile) {
                $media[$item->file->sha256] = self::PICTURE;
            }
        }

        return new TransferPackage(
            new Origin('a.example', ['https://a.example']),
            new DateTimeImmutable('2026-12-23T10:00:00-05:00'),
            [$items[0]->ref],
            $items,
            $media,
        );
    }
}
