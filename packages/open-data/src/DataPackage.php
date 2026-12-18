<?php

declare(strict_types=1);

namespace Phil\OpenData;

use Phil\OpenData\Contract\DatasetUrls;
use Phil\OpenData\Exception\PublicationRefused;

/**
 * The `datapackage.json` of a version (Frictionless Data Package 2.0): the dataset, its licence, and its CSV file with
 * the Table Schema of its columns and the SHA-256 of its bytes.
 */
final class DataPackage
{
    public const string PROFILE = 'https://datapackage.org/profiles/2.0/datapackage.json';

    /**
     * @return array<string, mixed>
     *
     * @throws PublicationRefused when the version is withdrawn
     */
    public static function describe(Dataset $dataset, Version $version, DatasetUrls $urls): array
    {
        if ($version->isWithdrawn()) {
            throw PublicationRefused::because(\sprintf('the version %s of "%s" is withdrawn', $version->day, $dataset->id));
        }

        $schema = [
            'fields' => array_map(self::field(...), $dataset->fields),
            'missingValues' => [''],
        ];

        if ($dataset->isAggregate() && [] !== $dataset->dimensions()) {
            $schema['primaryKey'] = array_map(static fn (Field $field): string => $field->name, $dataset->dimensions());
        }

        return array_filter([
            '$schema' => self::PROFILE,
            'name' => $dataset->id,
            'id' => AbsoluteUrl::checked($urls->landingPage($dataset)),
            'title' => $dataset->title,
            'description' => $dataset->description,
            'version' => $version->day,
            'created' => $version->publishedAt->format(\DATE_RFC3339),
            'homepage' => AbsoluteUrl::checked($urls->landingPage($dataset)),
            'keywords' => $dataset->keywords,
            'licenses' => [['name' => $dataset->licence->value, 'path' => $dataset->licence->url(), 'title' => $dataset->licence->title()]],
            'contributors' => [['title' => $dataset->publisher, 'roles' => ['publisher']]],
            'resources' => [[
                'name' => $dataset->id,
                'type' => 'table',
                'path' => AbsoluteUrl::checked($urls->csv($dataset, $version)),
                'format' => 'csv',
                'mediatype' => 'text/csv',
                'encoding' => 'utf-8',
                'bytes' => $version->bytes,
                'hash' => 'sha256:'.$version->sha256,
                'schema' => $schema,
            ]],
        ], static fn (mixed $value): bool => [] !== $value);
    }

    /**
     * @throws PublicationRefused when the version is withdrawn
     */
    public static function json(Dataset $dataset, Version $version, DatasetUrls $urls): string
    {
        return json_encode(self::describe($dataset, $version, $urls), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private static function field(Field $field): array
    {
        $described = ['name' => $field->name, 'type' => $field->type->value, 'title' => $field->title];

        if (null !== $field->description) {
            $described['description'] = $field->description;
        }

        return $described;
    }
}
