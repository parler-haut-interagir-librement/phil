<?php

declare(strict_types=1);

namespace Phil\OpenData\Tests\Unit;

use DateTimeImmutable;
use Phil\OpenData\AbsoluteUrl;
use Phil\OpenData\Contract\DatasetUrls;
use Phil\OpenData\DataPackage;
use Phil\OpenData\Dataset;
use Phil\OpenData\DcatCatalog;
use Phil\OpenData\Exception\InvalidOpenData;
use Phil\OpenData\Exception\PublicationRefused;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use Phil\OpenData\Licence;
use Phil\OpenData\PublishedDataset;
use Phil\OpenData\SchemaOrgDataset;
use Phil\OpenData\Version;
use Phil\StructuredData\Graph;
use Phil\StructuredData\JsonLd;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DataPackage::class)]
#[CoversClass(DcatCatalog::class)]
#[CoversClass(SchemaOrgDataset::class)]
#[CoversClass(AbsoluteUrl::class)]
#[CoversClass(Licence::class)]
final class DescriptionsTest extends TestCase
{
    public function testTheDataPackageOfANonPersonalDataset(): void
    {
        $dataset = Dataset::nonPersonal('budget', 'Budget', 'The budget.', Licence::CcBy, 'City', [
            new Field('item', FieldType::String, 'Item', 'What is paid for.'),
            new Field('amount', FieldType::Number, 'Amount'),
        ], ['finances']);
        $version = $this->version('budget');

        self::assertSame([
            '$schema' => 'https://datapackage.org/profiles/2.0/datapackage.json',
            'name' => 'budget',
            'id' => 'https://example.org/open-data/budget',
            'title' => 'Budget',
            'description' => 'The budget.',
            'version' => '2026-12-16',
            'created' => '2026-12-16T10:00:00-05:00',
            'homepage' => 'https://example.org/open-data/budget',
            'keywords' => ['finances'],
            'licenses' => [['name' => 'CC-BY-4.0', 'path' => 'https://creativecommons.org/licenses/by/4.0/', 'title' => 'Creative Commons Attribution 4.0 International']],
            'contributors' => [['title' => 'City', 'roles' => ['publisher']]],
            'resources' => [[
                'name' => 'budget',
                'type' => 'table',
                'path' => 'https://example.org/open-data/budget/2026-12-16.csv',
                'format' => 'csv',
                'mediatype' => 'text/csv',
                'encoding' => 'utf-8',
                'bytes' => 13,
                'hash' => 'sha256:'.hash('sha256', "item,amount\r\n"),
                'schema' => [
                    'fields' => [
                        ['name' => 'item', 'type' => 'string', 'title' => 'Item', 'description' => 'What is paid for.'],
                        ['name' => 'amount', 'type' => 'number', 'title' => 'Amount'],
                    ],
                    'missingValues' => [''],
                ],
            ]],
        ], DataPackage::describe($dataset, $version, $this->urls()));
    }

    public function testTheDataPackageOfAnAggregateGivesItsKeyAndLeavesOutEmptyKeywords(): void
    {
        $described = DataPackage::describe($this->members(), $this->version('members'), $this->urls());

        self::assertArrayNotHasKey('keywords', $described);
        self::assertSame([['name' => 'CC0-1.0', 'path' => 'https://creativecommons.org/publicdomain/zero/1.0/', 'title' => 'Creative Commons Zero v1.0 Universal']], $described['licenses']);
        self::assertSame([[
            'name' => 'members',
            'type' => 'table',
            'path' => 'https://example.org/open-data/members/2026-12-16.csv',
            'format' => 'csv',
            'mediatype' => 'text/csv',
            'encoding' => 'utf-8',
            'bytes' => 13,
            'hash' => 'sha256:'.hash('sha256', "item,amount\r\n"),
            'schema' => [
                'fields' => [
                    ['name' => 'region', 'type' => 'string', 'title' => 'Region'],
                    ['name' => 'members', 'type' => 'integer', 'title' => 'Members'],
                ],
                'missingValues' => [''],
                'primaryKey' => ['region'],
            ],
        ]], $described['resources']);
    }

    public function testAnAggregateWithoutDimensionsHasNoKey(): void
    {
        $total = Dataset::aggregate('total', 'Total', 'All.', Licence::Cc0, 'Club', [], new Field('members', FieldType::Integer, 'Members'), 'anon-7');
        $json = DataPackage::json($total, $this->version('total'), $this->urls());

        self::assertStringNotContainsString('primaryKey', $json);
        self::assertStringContainsString('"missingValues": [', $json);
    }

    public function testTheDataPackageIsWrittenAsJson(): void
    {
        $json = DataPackage::json($this->members(), $this->version('members'), $this->urls());

        self::assertStringContainsString("{\n    \"\$schema\": \"https://datapackage.org/profiles/2.0/datapackage.json\",", $json);
        self::assertStringContainsString('"title": "Membres à l’est"', $json);
    }

    public function testAWithdrawnVersionHasNoDataPackage(): void
    {
        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIs('The publication is refused: the version 2026-12-16 of "members" is withdrawn.');

        DataPackage::describe($this->members(), $this->version('members')->withdrawn(new DateTimeImmutable(), 'Failed.'), $this->urls());
    }

    public function testTheDcatCatalogue(): void
    {
        $entry = new PublishedDataset($this->members(), $this->version('members'), '2026-01-31');
        $catalog = DcatCatalog::describe('https://example.org/open-data/catalog.jsonld', 'Open data of the club', 'The club', 'https://example.org/', [$entry], $this->urls(), 'fr-CA');

        self::assertSame([
            'dcat' => 'http://www.w3.org/ns/dcat#',
            'dct' => 'http://purl.org/dc/terms/',
            'foaf' => 'http://xmlns.com/foaf/0.1/',
            'xsd' => 'http://www.w3.org/2001/XMLSchema#',
        ], $catalog['@context']);
        self::assertSame('https://example.org/open-data/catalog.jsonld', $catalog['@id']);
        self::assertSame('dcat:Catalog', $catalog['@type']);
        self::assertSame('Open data of the club', $catalog['dct:title']);
        self::assertSame(['@type' => 'foaf:Agent', 'foaf:name' => 'The club'], $catalog['dct:publisher']);
        self::assertSame(['@id' => 'https://example.org/'], $catalog['foaf:homepage']);
        self::assertSame('fr-CA', $catalog['dct:language']);
        self::assertSame([[
            '@id' => 'https://example.org/open-data/members',
            '@type' => 'dcat:Dataset',
            'dct:identifier' => 'members',
            'dct:title' => 'Membres à l’est',
            'dct:description' => 'Members by region.',
            'dcat:keyword' => [],
            'dct:publisher' => ['@type' => 'foaf:Agent', 'foaf:name' => 'Club'],
            'dct:license' => ['@id' => 'https://creativecommons.org/publicdomain/zero/1.0/'],
            'dct:issued' => ['@value' => '2026-01-31', '@type' => 'xsd:date'],
            'dct:modified' => ['@value' => '2026-12-16', '@type' => 'xsd:date'],
            'dcat:landingPage' => ['@id' => 'https://example.org/open-data/members'],
            'dcat:distribution' => [
                [
                    '@type' => 'dcat:Distribution',
                    'dcat:downloadURL' => ['@id' => 'https://example.org/open-data/members/2026-12-16.csv'],
                    'dcat:mediaType' => ['@id' => 'https://www.iana.org/assignments/media-types/text/csv'],
                    'dcat:byteSize' => ['@value' => '13', '@type' => 'xsd:nonNegativeInteger'],
                    'dct:license' => ['@id' => 'https://creativecommons.org/publicdomain/zero/1.0/'],
                ],
                [
                    '@type' => 'dcat:Distribution',
                    'dcat:downloadURL' => ['@id' => 'https://example.org/open-data/members/2026-12-16/datapackage.json'],
                    'dcat:mediaType' => ['@id' => 'https://www.iana.org/assignments/media-types/application/json'],
                    'dct:conformsTo' => ['@id' => 'https://datapackage.org/profiles/2.0/datapackage.json'],
                    'dct:license' => ['@id' => 'https://creativecommons.org/publicdomain/zero/1.0/'],
                ],
            ],
        ]], $catalog['dcat:dataset']);
    }

    public function testACatalogueWithoutLanguageLeavesItOut(): void
    {
        $catalog = DcatCatalog::describe('https://example.org/catalog', 'Open data', 'Club', 'https://example.org/', [], $this->urls());

        self::assertArrayNotHasKey('dct:language', $catalog);
        self::assertSame([], $catalog['dcat:dataset']);
    }

    public function testTheCatalogueIsWrittenAsJson(): void
    {
        $json = DcatCatalog::json('https://example.org/catalog', 'Données ouvertes', 'Club', 'https://example.org/', [], $this->urls());

        self::assertStringContainsString("{\n    \"@context\": {", $json);
        self::assertStringContainsString('"@id": "https://example.org/catalog"', $json);
        self::assertStringContainsString('"dct:title": "Données ouvertes"', $json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedCatalogues(): iterable
    {
        yield 'no title' => [' ', 'Club'];
        yield 'no publisher' => ['Open data', ''];
        yield 'blank publisher' => ['Open data', ' '];
    }

    #[DataProvider('refusedCatalogues')]
    public function testACatalogueHasATitleAndAPublisher(string $title, string $publisher): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: a catalogue has a title and a publisher.');

        DcatCatalog::describe('https://example.org/catalog', $title, $publisher, 'https://example.org/', [], $this->urls());
    }

    public function testTheSchemaOrgDataset(): void
    {
        $node = SchemaOrgDataset::of(new PublishedDataset($this->members(), $this->version('members'), '2026-01-31'), $this->urls());
        $json = JsonLd::encode(Graph::of($node));
        $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        self::assertSame(['Dataset'], $node->types);
        self::assertSame('https://example.org/open-data/members#dataset', $node->id);
        self::assertSame('Membres à l’est', $node->get('name'));
        self::assertSame('https://example.org/open-data/members', $node->get('url'));
        self::assertSame('Members by region.', $node->get('description'));
        self::assertSame('2026-01-31', $node->get('datePublished'));
        self::assertSame('2026-12-16', $node->get('dateModified'));
        self::assertSame('2026-12-16', $node->get('version'));
        self::assertSame('https://creativecommons.org/publicdomain/zero/1.0/', $node->get('license'));
        self::assertSame('members', $node->get('identifier'));
        self::assertTrue($node->get('isAccessibleForFree'));
        self::assertSame(['Region', 'Members'], $node->get('variableMeasured'));
        self::assertStringContainsString('"creator":{"@type":"Organization","name":"Club"}', $json);
        self::assertStringContainsString('"distribution":[{"@type":"DataDownload","encodingFormat":"text/csv","contentUrl":"https://example.org/open-data/members/2026-12-16.csv","contentSize":"13 B"}]', $json);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedUrls(): iterable
    {
        yield 'relative' => ['/open-data'];
        yield 'protocol-relative' => ['//example.org/x'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'ftp' => ['ftp://example.org/x'];
        yield 'no host' => ['https:///x'];
        yield 'user information' => ['https://user@example.org/'];
        yield 'space' => ['https://example.org/a b'];
        yield 'leading space' => [' https://example.org/'];
        yield 'trailing newline' => ["https://example.org/\n"];
        yield 'control character' => ["https://example.org/a\x01b"];
        yield 'delete' => ["https://example.org/a\x7Fb"];
    }

    #[DataProvider('refusedUrls')]
    public function testAnAddressIsAbsolute(string $url): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs(\sprintf('The open data is invalid: "%s" is not an absolute http or https URL.', $url));

        AbsoluteUrl::checked($url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedUrls(): iterable
    {
        yield 'host only' => ['https://example.org'];
        yield 'http' => ['http://example.org/open-data'];
        yield 'uppercase scheme' => ['HTTPS://example.org/'];
        yield 'query' => ['https://example.org?a=1'];
        yield 'fragment' => ['https://example.org#top'];
        yield 'port' => ['https://example.org:8443/x.csv'];
    }

    #[DataProvider('acceptedUrls')]
    public function testAnAbsoluteAddressIsKept(string $url): void
    {
        self::assertSame($url, AbsoluteUrl::checked($url));
    }

    /**
     * @return iterable<string, array{Licence, string, string}>
     */
    public static function licences(): iterable
    {
        yield 'CC0' => [Licence::Cc0, 'Creative Commons Zero v1.0 Universal', 'https://creativecommons.org/publicdomain/zero/1.0/'];
        yield 'CC BY' => [Licence::CcBy, 'Creative Commons Attribution 4.0 International', 'https://creativecommons.org/licenses/by/4.0/'];
        yield 'CC BY-SA' => [Licence::CcBySa, 'Creative Commons Attribution Share Alike 4.0 International', 'https://creativecommons.org/licenses/by-sa/4.0/'];
        yield 'OGL Canada' => [Licence::OpenGovernmentCanada, 'Open Government Licence - Canada', 'https://open.canada.ca/en/open-government-licence-canada'];
        yield 'ODbL' => [Licence::Odbl, 'Open Data Commons Open Database License v1.0', 'https://opendatacommons.org/licenses/odbl/1-0/'];
    }

    #[DataProvider('licences')]
    public function testALicenceHasItsTitleAndAddress(Licence $licence, string $title, string $url): void
    {
        self::assertSame($title, $licence->title());
        self::assertSame($url, $licence->url());
    }

    private function members(): Dataset
    {
        return Dataset::aggregate('members', 'Membres à l’est', 'Members by region.', Licence::Cc0, 'Club', [new Field('region', FieldType::String, 'Region')], new Field('members', FieldType::Integer, 'Members'), 'anon-7');
    }

    private function version(string $datasetId): Version
    {
        return Version::of($datasetId, '2026-12-16', new DateTimeImmutable('2026-12-16T10:00:00-05:00'), "item,amount\r\n", 0, 0);
    }

    private function urls(): DatasetUrls
    {
        return new class implements DatasetUrls {
            public function landingPage(Dataset $dataset): string
            {
                return 'https://example.org/open-data/'.$dataset->id;
            }

            public function csv(Dataset $dataset, Version $version): string
            {
                return \sprintf('https://example.org/open-data/%s/%s.csv', $dataset->id, $version->day);
            }

            public function dataPackage(Dataset $dataset, Version $version): string
            {
                return \sprintf('https://example.org/open-data/%s/%s/datapackage.json', $dataset->id, $version->day);
            }
        };
    }
}
