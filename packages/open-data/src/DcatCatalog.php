<?php

declare(strict_types=1);

namespace Phil\OpenData;

use Phil\OpenData\Contract\DatasetUrls;
use Phil\OpenData\Exception\InvalidOpenData;

/**
 * The catalogue of the site in DCAT 3 (W3C, 2024), as JSON-LD: what the portals of open data harvest. Each dataset
 * gives its latest version as two distributions, the CSV file and its `datapackage.json`.
 */
final class DcatCatalog
{
    private const array CONTEXT = [
        'dcat' => 'http://www.w3.org/ns/dcat#',
        'dct' => 'http://purl.org/dc/terms/',
        'foaf' => 'http://xmlns.com/foaf/0.1/',
        'xsd' => 'http://www.w3.org/2001/XMLSchema#',
    ];

    /**
     * @param string                 $url       the address the catalogue is served at
     * @param string                 $homepage  the home page of the site
     * @param list<PublishedDataset> $published as `OpenData::published()` gives them
     * @param ?string                $language  the BCP 47 tag of the language of the texts
     *
     * @return array<string, mixed>
     *
     * @throws InvalidOpenData when an address is not an absolute http or https URL, or a text is empty
     */
    public static function describe(string $url, string $title, string $publisher, string $homepage, array $published, DatasetUrls $urls, ?string $language = null): array
    {
        if ('' === trim($title) || '' === trim($publisher)) {
            throw InvalidOpenData::because('a catalogue has a title and a publisher');
        }

        return array_filter([
            '@context' => self::CONTEXT,
            '@id' => AbsoluteUrl::checked($url),
            '@type' => 'dcat:Catalog',
            'dct:title' => $title,
            'dct:publisher' => ['@type' => 'foaf:Agent', 'foaf:name' => $publisher],
            'foaf:homepage' => ['@id' => AbsoluteUrl::checked($homepage)],
            'dct:language' => $language,
            'dcat:dataset' => array_map(static fn (PublishedDataset $entry): array => self::dataset($entry, $urls), $published),
        ], static fn (mixed $value): bool => null !== $value);
    }

    /**
     * @param list<PublishedDataset> $published
     *
     * @throws InvalidOpenData when an address is not an absolute http or https URL, or a text is empty
     */
    public static function json(string $url, string $title, string $publisher, string $homepage, array $published, DatasetUrls $urls, ?string $language = null): string
    {
        return json_encode(self::describe($url, $title, $publisher, $homepage, $published, $urls, $language), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private static function dataset(PublishedDataset $entry, DatasetUrls $urls): array
    {
        $dataset = $entry->dataset;
        $latest = $entry->latest;
        $landingPage = AbsoluteUrl::checked($urls->landingPage($dataset));

        return [
            '@id' => $landingPage,
            '@type' => 'dcat:Dataset',
            'dct:identifier' => $dataset->id,
            'dct:title' => $dataset->title,
            'dct:description' => $dataset->description,
            'dcat:keyword' => $dataset->keywords,
            'dct:publisher' => ['@type' => 'foaf:Agent', 'foaf:name' => $dataset->publisher],
            'dct:license' => ['@id' => $dataset->licence->url()],
            'dct:issued' => ['@value' => $entry->firstPublished, '@type' => 'xsd:date'],
            'dct:modified' => ['@value' => $latest->day, '@type' => 'xsd:date'],
            'dcat:landingPage' => ['@id' => $landingPage],
            'dcat:distribution' => [
                [
                    '@type' => 'dcat:Distribution',
                    'dcat:downloadURL' => ['@id' => AbsoluteUrl::checked($urls->csv($dataset, $latest))],
                    'dcat:mediaType' => ['@id' => 'https://www.iana.org/assignments/media-types/text/csv'],
                    'dcat:byteSize' => ['@value' => (string) $latest->bytes, '@type' => 'xsd:nonNegativeInteger'],
                    'dct:license' => ['@id' => $dataset->licence->url()],
                ],
                [
                    '@type' => 'dcat:Distribution',
                    'dcat:downloadURL' => ['@id' => AbsoluteUrl::checked($urls->dataPackage($dataset, $latest))],
                    'dcat:mediaType' => ['@id' => 'https://www.iana.org/assignments/media-types/application/json'],
                    'dct:conformsTo' => ['@id' => DataPackage::PROFILE],
                    'dct:license' => ['@id' => $dataset->licence->url()],
                ],
            ],
        ];
    }
}
