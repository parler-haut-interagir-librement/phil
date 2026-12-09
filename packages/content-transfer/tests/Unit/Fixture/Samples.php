<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\TransferPackage;

/**
 * A page of the source site with its picture, its author and a page it links, the picture by its address.
 */
final class Samples
{
    public const string PICTURE = "\x89PNG picture";

    private function __construct()
    {
    }

    public static function origin(): Origin
    {
        return new Origin('site.example', ['https://site.example']);
    }

    public static function page(): Item
    {
        return new Item(new ItemRef('page', '1'), [
            'title' => 'Le donjon',
            'body' => '<img src="https://site.example/media/plan.png"> Voir https://site.example/p/2 et https://site.example/p/9.',
        ], [new ItemRef('media', 'plan'), new ItemRef('author', 'ana'), new ItemRef('page', '2')], 'https://site.example/p/1');
    }

    public static function picture(): Item
    {
        return new Item(new ItemRef('media', 'plan'), ['alt' => 'Plan'], [], 'https://site.example/media/plan.png', MediaFile::of('plan.png', 'image/png', self::PICTURE));
    }

    public static function author(): Item
    {
        return new Item(new ItemRef('author', 'ana'), ['handle' => 'ana', 'name' => 'Ana']);
    }

    public static function linked(): Item
    {
        return new Item(new ItemRef('page', '2'), ['title' => 'La crypte', 'body' => 'Retour : https://site.example/p/1'], [new ItemRef('page', '1')], 'https://site.example/p/2');
    }

    public static function package(): TransferPackage
    {
        $picture = self::picture();

        return new TransferPackage(
            self::origin(),
            new DateTimeImmutable('2026-12-05T10:00:00+00:00'),
            [new ItemRef('page', '1')],
            [self::page(), $picture, self::author(), self::linked()],
            [hash('sha256', self::PICTURE) => self::PICTURE],
        );
    }
}
