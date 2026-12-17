<?php

declare(strict_types=1);

namespace Phil\OpenData;

use Phil\OpenData\Contract\DatasetUrls;
use Phil\StructuredData\Node;
use Phil\StructuredData\Type\CreativeWork;
use Phil\StructuredData\Type\Organization;

/**
 * The schema.org `Dataset` of the page that presents a dataset, which Google Dataset Search reads: a node of
 * phil/structured-data, for the graph of the page.
 */
final class SchemaOrgDataset
{
    /**
     * @throws Exception\InvalidOpenData when an address is not an absolute http or https URL
     */
    public static function of(PublishedDataset $entry, DatasetUrls $urls): Node
    {
        $dataset = $entry->dataset;
        $latest = $entry->latest;
        $landingPage = AbsoluteUrl::checked($urls->landingPage($dataset));

        return CreativeWork::of(
            $dataset->title,
            id: $landingPage.'#dataset',
            url: $landingPage,
            description: $dataset->description,
            datePublished: $entry->firstPublished,
            dateModified: $latest->day,
            license: $dataset->licence->url(),
            type: 'Dataset',
            properties: [
                'identifier' => $dataset->id,
                'keywords' => $dataset->keywords,
                'creator' => Organization::of($dataset->publisher),
                'isAccessibleForFree' => true,
                'version' => $latest->day,
                'variableMeasured' => array_map(static fn (Field $field): string => $field->title, $dataset->fields),
                'distribution' => [
                    Node::of('DataDownload', [
                        'encodingFormat' => 'text/csv',
                        'contentUrl' => AbsoluteUrl::checked($urls->csv($dataset, $latest)),
                        'contentSize' => \sprintf('%d B', $latest->bytes),
                    ]),
                ],
            ],
        );
    }
}
