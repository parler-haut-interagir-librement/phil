<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use Closure;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Series;
use Psr\Clock\ClockInterface;
use Uri\WhatWg\Url;

/**
 * The structured data of schema.org for a series and its entries, in JSON-LD: a `CreativeWorkSeries` whose `hasPart`
 * lists the entries out, by position, and the `isPartOf` of an entry. The addresses are given by the application,
 * already parsed: the package reads none.
 */
final readonly class SeriesJsonLd
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    /**
     * The series, with the entries already out; an entry whose date is still to come is left out.
     *
     * @param Closure(Entry): Url $entryUrl the address of the page of an entry
     *
     * @return array<string, mixed>
     */
    public function series(TableOfContents $contents, Url $url, Closure $entryUrl): array
    {
        $now = $this->clock->now();
        $parts = [];

        foreach ($contents->entries as $entry) {
            if ($entry->publishedAt() <= $now) {
                $parts[] = ['@type' => 'CreativeWork', 'name' => $entry->title(), 'url' => $entryUrl($entry)->toAsciiString(), 'position' => $entry->position()];
            }
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'CreativeWorkSeries',
            'name' => $contents->series->title(),
            'url' => $url->toAsciiString(),
            'hasPart' => $parts,
        ];
    }

    /**
     * What the structured data of an entry's page adds: the series it is part of, and its position in it.
     *
     * @return array{isPartOf: array{'@type': string, name: string, url: string}, position: int}
     */
    public function partOf(Series $series, Url $seriesUrl, Entry $entry): array
    {
        return [
            'isPartOf' => ['@type' => 'CreativeWorkSeries', 'name' => $series->title(), 'url' => $seriesUrl->toAsciiString()],
            'position' => $entry->position(),
        ];
    }
}
