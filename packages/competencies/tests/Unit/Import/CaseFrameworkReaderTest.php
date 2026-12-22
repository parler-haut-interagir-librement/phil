<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit\Import;

use Phil\Competencies\AssociationType;
use Phil\Competencies\Competency;
use Phil\Competencies\Exception\InvalidImport;
use Phil\Competencies\Import\CaseFrameworkReader;
use Phil\Competencies\Import\ImportResult;
use Phil\Competencies\Origin;
use Phil\Competencies\Scale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CaseFrameworkReader::class)]
#[CoversClass(ImportResult::class)]
#[CoversClass(InvalidImport::class)]
final class CaseFrameworkReaderTest extends TestCase
{
    private const string DOC = 'doc-0001';

    /**
     * @return array<string, mixed>
     */
    private function association(string $type, string $origin, string $destination, ?int $sequence = null): array
    {
        $association = [
            'identifier' => 'as-'.$origin.'-'.$type.'-'.$destination,
            'associationType' => $type,
            'originNodeURI' => ['title' => $origin, 'identifier' => $origin, 'uri' => 'https://case.example/uri/'.$origin],
            'destinationNodeURI' => ['title' => $destination, 'identifier' => $destination, 'uri' => 'https://case.example/uri/'.$destination],
        ];

        return null === $sequence ? $association : [...$association, 'sequenceNumber' => $sequence];
    }

    /**
     * @return array<string, mixed>
     */
    private function package(): array
    {
        return [
            'CFDocument' => ['identifier' => self::DOC, 'uri' => 'https://case.example/uri/'.self::DOC, 'title' => 'Digital skills', 'version' => '2.1', 'creator' => 'Board'],
            'CFItems' => [
                ['identifier' => 'i-search', 'fullStatement' => 'Search for information with a search engine.', 'abbreviatedStatement' => 'Search', 'humanCodingScheme' => '1.2', 'uri' => 'https://case.example/uri/i-search', 'CFItemType' => 'Competency'],
                ['identifier' => 'i-info', 'fullStatement' => 'Information', 'humanCodingScheme' => '1'],
                ['identifier' => 'i-browse', 'fullStatement' => 'Browse', 'humanCodingScheme' => '1.1', 'uri' => 'not a url'],
                ['identifier' => 'i-comm', 'fullStatement' => 'Communication'],
            ],
            'CFAssociations' => [
                $this->association('isChildOf', 'i-search', 'i-info', 2),
                $this->association('isChildOf', 'i-browse', 'i-info', 1),
                $this->association('isChildOf', 'i-info', self::DOC, 2),
                $this->association('isChildOf', 'i-comm', self::DOC, 1),
                $this->association('isChildOf', 'i-search', 'i-comm', 3),
                $this->association('precedes', 'i-browse', 'i-search'),
                $this->association('precedes', 'i-browse', 'i-search'),
                $this->association('exactMatchOf', 'i-comm', 'outside'),
                $this->association('exemplar', 'i-comm', 'i-info'),
                $this->association('isChildOf', 'outside', 'i-info'),
            ],
        ];
    }

    /**
     * @param array<array-key, mixed> $package
     */
    private function read(array $package): ImportResult
    {
        return new CaseFrameworkReader()->read(json_encode($package, \JSON_THROW_ON_ERROR), Scale::binary());
    }

    public function testAPackageBecomesAFramework(): void
    {
        $result = $this->read($this->package());
        $framework = $result->framework;

        self::assertSame(self::DOC, $framework->id);
        self::assertSame('Digital skills', $framework->title);
        self::assertSame('2.1', $framework->version);
        self::assertSame('https://case.example/uri/'.self::DOC, $framework->uri?->toString());
        self::assertSame(Origin::Case, $framework->origin);
        self::assertSame(['i-comm', 'i-info', 'i-browse', 'i-search'], array_map(static fn (Competency $competency): string => $competency->id, $framework->competencies()));

        $search = $framework->get('i-search');
        self::assertSame('Search', $search->name);
        self::assertSame('Search for information with a search engine.', $search->description);
        self::assertSame('1.2', $search->code);
        self::assertSame('i-info', $search->parentId);
        self::assertSame('https://case.example/uri/i-search', $search->uri?->toString());

        $info = $framework->get('i-info');
        self::assertSame('Information', $info->name);
        self::assertSame('', $info->description);
        self::assertNull($info->parentId);
        self::assertNull($framework->get('i-browse')->uri);

        self::assertCount(1, $framework->associations);
        self::assertSame(AssociationType::Precedes, $framework->associations[0]->type);
        self::assertSame('i-browse', $framework->associations[0]->originId);

        self::assertSame([
            'association outside the items of the package' => 1,
            'association type "exemplar"' => 1,
            'isChildOf association outside the items of the package' => 1,
            'second parent of an item' => 1,
            'uri that is not an absolute web address' => 1,
        ], $result->skipped);
        self::assertSame(5, $result->skippedCount());
    }

    public function testAWrappedPackageAndAMinimalOneAreRead(): void
    {
        $result = $this->read(['CFPackage' => ['CFDocument' => ['identifier' => 'd', 'title' => 'T']]]);

        self::assertSame('d', $result->framework->id);
        self::assertSame('', $result->framework->version);
        self::assertNull($result->framework->uri);
        self::assertCount(0, $result->framework);
        self::assertSame([], $result->skipped);
        self::assertSame(0, $result->skippedCount());
    }

    public function testItemsWithoutASequenceComeAfterInTheirOrder(): void
    {
        $framework = $this->read([
            'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
            'CFItems' => [
                ['identifier' => 'x', 'fullStatement' => 'X'],
                ['identifier' => 'y', 'fullStatement' => 'Y'],
                ['identifier' => 'z', 'fullStatement' => 'Z'],
                ['identifier' => 'w', 'fullStatement' => 'W'],
            ],
            'CFAssociations' => [
                $this->association('isChildOf', 'z', 'd', 5),
                $this->association('isChildOf', 'y', 'd'),
                $this->association('isChildOf', 'w', 'd', -1),
                $this->association('isChildOf', 'x', 'x'),
            ],
        ])->framework;

        self::assertSame(['w', 'z', 'x', 'y'], array_map(static fn (Competency $competency): string => $competency->id, $framework->competencies()));
    }

    public function testAnItemUnderTheDocumentKeepsThatPlace(): void
    {
        $result = $this->read([
            'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
            'CFItems' => [['identifier' => 'x', 'fullStatement' => 'X'], ['identifier' => 'y', 'fullStatement' => 'Y']],
            'CFAssociations' => [
                $this->association('isChildOf', 'x', 'd'),
                $this->association('isChildOf', 'x', 'y'),
                $this->association('isChildOf', 'y', 'y'),
            ],
        ]);

        self::assertNull($result->framework->get('x')->parentId);
        self::assertNull($result->framework->get('y')->parentId);
        self::assertSame(['isChildOf association outside the items of the package' => 1, 'second parent of an item' => 1], $result->skipped);
    }

    public function testATopLevelDocumentWinsOverAWrappedOne(): void
    {
        $result = $this->read([
            'CFDocument' => ['identifier' => 'top', 'title' => 'T'],
            'CFPackage' => ['CFDocument' => ['identifier' => 'inner', 'title' => 'T']],
        ]);

        self::assertSame('top', $result->framework->id);
    }

    public function testAWrappedPackageThatIsNotAnObjectIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('The import is refused at "/CFDocument": a JSON object is expected.');

        $this->read(['CFPackage' => 'x']);
    }

    public function testEveryKeptAssociationTypeIsRead(): void
    {
        $associations = [];

        foreach (AssociationType::cases() as $type) {
            $associations[] = $this->association($type->value, 'a', 'b');
        }

        $associations[] = $this->association('isRelatedTo', 'a', 'a');

        $result = $this->read([
            'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
            'CFItems' => [['identifier' => 'a', 'fullStatement' => 'A'], ['identifier' => 'b', 'fullStatement' => 'B']],
            'CFAssociations' => $associations,
        ]);

        self::assertCount(6, $result->framework->associations);
        self::assertSame(['association outside the items of the package' => 1], $result->skipped);
    }

    public function testATypeNameIsShownShort(): void
    {
        $result = $this->read([
            'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
            'CFItems' => [['identifier' => 'a', 'fullStatement' => 'A'], ['identifier' => 'b', 'fullStatement' => 'B']],
            'CFAssociations' => [$this->association(str_repeat('t', 100), 'a', 'b')],
        ]);

        self::assertSame(['association type "'.str_repeat('t', 64).'"' => 1], $result->skipped);
    }

    public function testAMultibyteTypeNameIsShownShort(): void
    {
        $result = $this->read([
            'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
            'CFItems' => [['identifier' => 'a', 'fullStatement' => 'A'], ['identifier' => 'b', 'fullStatement' => 'B']],
            'CFAssociations' => [$this->association(str_repeat('é', 100), 'a', 'b')],
        ]);

        self::assertSame(['association type "'.str_repeat('é', 64).'"' => 1], $result->skipped);
    }

    public function testAnItemParentedOutsideThePackageIsSkipped(): void
    {
        $result = $this->read([
            'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
            'CFItems' => [['identifier' => 'a', 'fullStatement' => 'A'], ['identifier' => 'b', 'fullStatement' => 'B']],
            'CFAssociations' => [$this->association('isChildOf', 'a', 'unknown'), $this->association('isChildOf', 'b', 'a')],
        ]);

        self::assertNull($result->framework->get('a')->parentId);
        self::assertSame('a', $result->framework->get('b')->parentId);
        self::assertSame(['isChildOf association outside the items of the package' => 1], $result->skipped);
    }

    public function testItemsAreOrderedByTheirSequence(): void
    {
        $framework = $this->read([
            'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
            'CFItems' => [
                ['identifier' => 'a', 'fullStatement' => 'A'],
                ['identifier' => 'b', 'fullStatement' => 'B'],
                ['identifier' => 'c', 'fullStatement' => 'C'],
                ['identifier' => 'e', 'fullStatement' => 'E'],
            ],
            'CFAssociations' => [
                $this->association('isChildOf', 'a', 'd', 3),
                $this->association('isChildOf', 'b', 'd', 2),
                $this->association('isChildOf', 'c', 'd', 1),
            ],
        ])->framework;

        self::assertSame(['c', 'b', 'a', 'e'], array_map(static fn (Competency $competency): string => $competency->id, $framework->competencies()));
    }

    public function testTheFieldsOfAnItemAreTrimmed(): void
    {
        $result = $this->read([
            'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
            'CFItems' => [
                ['identifier' => 'a', 'fullStatement' => 'Full', 'abbreviatedStatement' => '   ', 'humanCodingScheme' => ' 1.1 ', 'uri' => '   '],
            ],
        ]);

        $item = $result->framework->get('a');
        self::assertSame('Full', $item->name);
        self::assertSame('', $item->description);
        self::assertSame('1.1', $item->code);
        self::assertNull($item->uri);
        self::assertSame([], $result->skipped);
    }

    public function testAFrameworkRefusedIsRefusedWithoutADoubleStop(): void
    {
        try {
            $this->read([
                'CFDocument' => ['identifier' => 'd', 'title' => 'T'],
                'CFItems' => [['identifier' => 'a', 'fullStatement' => 'A'], ['identifier' => 'b', 'fullStatement' => 'B']],
                'CFAssociations' => [$this->association('isChildOf', 'a', 'b'), $this->association('isChildOf', 'b', 'a')],
            ]);
            self::fail('The package is accepted.');
        } catch (InvalidImport $invalidImport) {
            self::assertSame('The import is refused: The competency framework is refused: the competency "a" is its own ancestor.', $invalidImport->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $doc = '"CFDocument": {"identifier": "d", "title": "T"}';
        $item = '{"identifier": "a", "fullStatement": "A"}';

        yield 'not JSON' => ['{', 'The import is refused: the package is not valid JSON: Syntax error'];
        yield 'too deep' => [str_repeat('[', 40).str_repeat(']', 40), 'The import is refused: the package is not valid JSON: Maximum stack depth exceeded'];
        yield 'a list' => ['[1]', 'The import is refused at "": a CASE package is a JSON object.'];
        yield 'a string' => ['"x"', 'The import is refused at "": a CASE package is a JSON object.'];
        yield 'no document' => ['{"CFItems": []}', 'The import is refused at "/CFDocument": a JSON object is expected.'];
        yield 'a document as a list' => ['{"CFDocument": [1]}', 'The import is refused at "/CFDocument": a JSON object is expected.'];
        yield 'a document without identifier' => ['{"CFDocument": {"title": "T"}}', 'The import is refused at "/CFDocument/identifier": a non-empty string is required.'];
        yield 'a blank title' => ['{"CFDocument": {"identifier": "d", "title": " "}}', 'The import is refused at "/CFDocument/title": a non-empty string is required.'];
        yield 'a version as a number' => ['{"CFDocument": {"identifier": "d", "title": "T", "version": 2}}', 'The import is refused at "/CFDocument/version": a string is expected.'];
        yield 'items as an object' => ['{'.$doc.', "CFItems": {"a": 1}}', 'The import is refused at "/CFItems": a JSON array is expected.'];
        yield 'associations as a string' => ['{'.$doc.', "CFAssociations": "x"}', 'The import is refused at "/CFAssociations": a JSON array is expected.'];
        yield 'an item as a string' => ['{'.$doc.', "CFItems": ["a"]}', 'The import is refused at "/CFItems/0": a JSON object is expected.'];
        yield 'an item without identifier' => ['{'.$doc.', "CFItems": [{"fullStatement": "A"}]}', 'The import is refused at "/CFItems/0/identifier": a non-empty string is required.'];
        yield 'an item without statement' => ['{'.$doc.', "CFItems": [{"identifier": "a"}]}', 'The import is refused at "/CFItems/0/fullStatement": a non-empty string is required.'];
        yield 'an item twice' => ['{'.$doc.', "CFItems": ['.$item.', '.$item.']}', 'The import is refused at "/CFItems/1/identifier": the package holds this item twice.'];
        yield 'an association without type' => ['{'.$doc.', "CFAssociations": [{"originNodeURI": {"identifier": "a"}, "destinationNodeURI": {"identifier": "b"}}]}', 'The import is refused at "/CFAssociations/0/associationType": a non-empty string is required.'];
        yield 'an association without origin' => ['{'.$doc.', "CFAssociations": [{"associationType": "precedes", "destinationNodeURI": {"identifier": "b"}}]}', 'The import is refused at "/CFAssociations/0/originNodeURI": a JSON object is expected.'];
        yield 'a destination without identifier' => ['{'.$doc.', "CFAssociations": [{"associationType": "precedes", "originNodeURI": {"identifier": "a"}, "destinationNodeURI": {}}]}', 'The import is refused at "/CFAssociations/0/destinationNodeURI/identifier": a non-empty string is required.'];
        yield 'a sequence as a string' => ['{'.$doc.', "CFItems": ['.$item.'], "CFAssociations": [{"associationType": "isChildOf", "originNodeURI": {"identifier": "a"}, "destinationNodeURI": {"identifier": "d"}, "sequenceNumber": "1"}]}', 'The import is refused at "/CFAssociations/0/sequenceNumber": a sequence number is an integer.'];
        yield 'a cycle' => ['{'.$doc.', "CFItems": ['.$item.', {"identifier": "b", "fullStatement": "B"}], "CFAssociations": [{"associationType": "isChildOf", "originNodeURI": {"identifier": "a"}, "destinationNodeURI": {"identifier": "b"}}, {"associationType": "isChildOf", "originNodeURI": {"identifier": "b"}, "destinationNodeURI": {"identifier": "a"}}]}', 'The import is refused: The competency framework is refused: the competency "a" is its own ancestor.'];
    }

    #[DataProvider('refused')]
    public function testAPackageIsRefusedWithTheMemberAtFault(string $json, string $message): void
    {
        $this->expectException(InvalidImport::class);
        $this->expectExceptionMessageIsOrContains($message);

        new CaseFrameworkReader()->read($json, Scale::binary());
    }

    public function testTheCauseIsKept(): void
    {
        foreach (['{', '{"CFDocument": {"identifier": "d", "title": "T", "version": "'.str_repeat('v', 65).'"}}'] as $json) {
            try {
                new CaseFrameworkReader()->read($json, Scale::binary());
                self::fail('The package is accepted.');
            } catch (InvalidImport $invalidImport) {
                self::assertNotNull($invalidImport->getPrevious());
            }
        }
    }

    public function testTheSizeIsBounded(): void
    {
        $json = '{"CFDocument": {"identifier": "d", "title": "T"}}';

        self::assertSame('d', new CaseFrameworkReader(\strlen($json))->read($json, Scale::binary())->framework->id);

        $this->expectExceptionMessageIsOrContains(\sprintf('the package holds %d bytes; at most %d are read', \strlen($json), \strlen($json) - 1));

        new CaseFrameworkReader(\strlen($json) - 1)->read($json, Scale::binary());
    }

    public function testThirtyTwoLevelsOfJsonAreRead(): void
    {
        $deep = str_repeat('[', 29).str_repeat(']', 29);
        $json = '{"CFDocument": {"identifier": "d", "title": "T", "extra": '.$deep.'}}';

        self::assertSame('d', new CaseFrameworkReader()->read($json, Scale::binary())->framework->id);
    }

    public function testTheNumberOfItemsIsBounded(): void
    {
        $items = [];

        for ($i = 0; $i <= 10_000; ++$i) {
            $items[] = ['identifier' => 'i'.$i, 'fullStatement' => 'I'];
        }

        $this->expectExceptionMessageIsOrContains('The import is refused at "/CFItems": a framework holds at most 10000 competencies.');

        $this->read(['CFDocument' => ['identifier' => 'd', 'title' => 'T'], 'CFItems' => $items]);
    }

    public function testTenThousandItemsAreRead(): void
    {
        $items = [];

        for ($i = 0; $i < 10_000; ++$i) {
            $items[] = ['identifier' => 'i'.$i, 'fullStatement' => 'I'];
        }

        self::assertCount(10_000, $this->read(['CFDocument' => ['identifier' => 'd', 'title' => 'T'], 'CFItems' => $items])->framework);
    }

    public function testTheNumberOfAssociationsIsBounded(): void
    {
        // Integers instead of associations: the bound is checked before the first one is read, and 200,000 decoded
        // associations take 300 MB.
        $package = static fn (int $count): array => ['CFDocument' => ['identifier' => 'd', 'title' => 'T'], 'CFAssociations' => array_fill(0, $count, 0)];

        try {
            $this->read($package(200_000));
            self::fail('The package is accepted.');
        } catch (InvalidImport $invalidImport) {
            self::assertSame('The import is refused at "/CFAssociations/0": a JSON object is expected.', $invalidImport->getMessage());
        }

        $this->expectExceptionMessageIsOrContains('The import is refused at "/CFAssociations": a package holds at most 200000 associations.');

        $this->read($package(200_001));
    }

    public function testTheAssociationsSetAsideForOneReasonAreCounted(): void
    {
        $result = $this->read(['CFDocument' => ['identifier' => 'd', 'title' => 'T'], 'CFAssociations' => array_fill(0, 3, $this->association('exemplar', 'a', 'b'))]);

        self::assertSame(['association type "exemplar"' => 3], $result->skipped);
        self::assertSame(3, $result->skippedCount());
    }

    public function testABigIntegerSequenceIsRefusedAsAString(): void
    {
        $this->expectExceptionMessageIsOrContains('a sequence number is an integer');

        new CaseFrameworkReader()->read('{"CFDocument": {"identifier": "d", "title": "T"}, "CFItems": [{"identifier": "a", "fullStatement": "A"}], "CFAssociations": [{"associationType": "isChildOf", "originNodeURI": {"identifier": "a"}, "destinationNodeURI": {"identifier": "d"}, "sequenceNumber": 99999999999999999999}]}', Scale::binary());
    }
}
