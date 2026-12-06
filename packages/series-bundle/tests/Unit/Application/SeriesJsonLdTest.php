<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\SeriesBundle\Application\SeriesJsonLd;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use Phil\SeriesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Uri\WhatWg\Url;

#[CoversClass(SeriesJsonLd::class)]
final class SeriesJsonLdTest extends TestCase
{
    public function testTheSeriesListsTheEntriesOut(): void
    {
        $world = new World(new InMemorySeriesRepository());
        [$id, [, $two, $three]] = $world->series('Linear algebra', '1', '2', '3');
        $world->entries->schedule($two, new DateTimeImmutable('2026-12-03 10:00 UTC'));
        $world->entries->schedule($three, new DateTimeImmutable('2026-12-03 10:00:01 UTC'));

        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'CreativeWorkSeries',
            'name' => 'Linear algebra',
            'url' => 'https://xn--exmple-cua.org/series/algebra',
            'hasPart' => [
                ['@type' => 'CreativeWork', 'name' => 'Lesson 1', 'url' => 'https://example.org/lessons/1', 'position' => 1],
                ['@type' => 'CreativeWork', 'name' => 'Lesson 2', 'url' => 'https://example.org/lessons/2', 'position' => 2],
            ],
        ], $world->jsonLd->series(
            $world->navigation->tableOfContents($id),
            new Url('https://exämple.org/series/algebra'),
            static fn (Entry $entry): Url => new Url('https://example.org/lessons/'.$entry->target()->id),
        ));
    }

    public function testAnEntryIsPartOfItsSeries(): void
    {
        $world = new World(new InMemorySeriesRepository());
        [$id, [, $two]] = $world->series('Linear algebra', '1', '2');

        self::assertSame([
            'isPartOf' => ['@type' => 'CreativeWorkSeries', 'name' => 'Linear algebra', 'url' => 'https://example.org/series/a%20b'],
            'position' => 2,
        ], $world->jsonLd->partOf($world->catalog->get($id), new Url('https://example.org/series/a b'), $world->entries->get($two)));
    }
}
