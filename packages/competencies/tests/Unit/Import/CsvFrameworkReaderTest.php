<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit\Import;

use Override;
use Phil\Competencies\AggregationKind;
use Phil\Competencies\Competency;
use Phil\Competencies\Exception\InvalidImport;
use Phil\Competencies\Framework;
use Phil\Competencies\Import\CsvFrameworkReader;
use Phil\Competencies\Origin;
use Phil\Competencies\Scale;
use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Source\SourceLimits;
use Phil\ImportWizard\Source\SourceRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CsvFrameworkReader::class)]
#[CoversClass(InvalidImport::class)]
final class CsvFrameworkReaderTest extends TestCase
{
    private function read(string $csv): Framework
    {
        return new CsvFrameworkReader()->fromString($csv, 'fw', 'Digital skills', Scale::binary(), '1.0');
    }

    public function testAFileBecomesAFramework(): void
    {
        $framework = $this->read(<<<'CSV'
            id,parent,code,name,description,url,rule
            1.1,1,1.1,Browse,"Opens pages, follows links",https://frameworks.example/c/1.1,
            1,,1,Information,,,at-least:1
            1.2,1,1.2,Search,,,
            2,,2,Communication,,,manual
            CSV);

        self::assertSame('fw', $framework->id);
        self::assertSame('Digital skills', $framework->title);
        self::assertSame('1.0', $framework->version);
        self::assertSame(Origin::Local, $framework->origin);
        self::assertSame(['1', '1.1', '1.2', '2'], array_map(static fn (Competency $competency): string => $competency->id, $framework->competencies()));

        $browse = $framework->get('1.1');
        self::assertSame('Browse', $browse->name);
        self::assertSame('1', $browse->parentId);
        self::assertSame('1.1', $browse->code);
        self::assertSame('Opens pages, follows links', $browse->description);
        self::assertSame('https://frameworks.example/c/1.1', $browse->uri?->toString());
        self::assertSame(AggregationKind::All, $browse->rule->kind);
        self::assertSame('at-least:1', $framework->get('1')->rule->toString());
        self::assertSame('manual', $framework->get('2')->rule->toString());
        self::assertNull($framework->get('1')->parentId);
        self::assertNull($framework->get('1.2')->uri);
    }

    public function testFrenchHeadersInAnyCaseAndBlankRowsAreRead(): void
    {
        $framework = new CsvFrameworkReader()->fromString("Identifiant;Nom;Parent Id;Règle;Full_Statement\r\na;Lire;;all;Lire un texte\r\n;;;;\r\nb;Écrire;a;;\r\n", 'fw', 'T', Scale::binary());

        self::assertSame('', $framework->version);
        self::assertSame('Lire', $framework->get('a')->name);
        self::assertSame('Lire un texte', $framework->get('a')->description);
        self::assertSame('a', $framework->get('b')->parentId);
        self::assertCount(2, $framework);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function aliases(): iterable
    {
        foreach ([
            'id' => ['identifier', 'identifiant'],
            'name' => ['nom', 'statement', 'énoncé', 'title', 'titre'],
            'parent' => ['parent', 'parent_id', 'parent identifier', 'parent-identifiant'],
            'code' => ['code', 'human coding scheme'],
            'description' => ['description', 'full statement'],
            'url' => ['url', 'uri', 'adresse'],
            'rule' => ['rule', 'aggregation', 'règle', 'cumul'],
        ] as $column => $headers) {
            foreach ($headers as $header) {
                yield $header => [$column, $header];
            }
        }
    }

    #[DataProvider('aliases')]
    public function testEveryHeaderNamesItsColumn(string $column, string $header): void
    {
        $columns = ['id' => 'id', 'name' => 'name', $column => $header];
        $values = ['id' => 'b', 'name' => 'B', 'parent' => 'a', 'code' => '9', 'description' => 'Desc', 'url' => 'https://frameworks.example/b', 'rule' => 'manual'];
        $csv = implode(',', $columns)."\na,A\n".implode(',', array_map(static fn (string $key): string => $values[$key], array_keys($columns)))."\n";

        $competency = $this->read($csv)->get('b');

        $read = [
            'id' => $competency->id,
            'name' => 'id' === $column ? 'B' : $competency->name,
            'parent' => $competency->parentId,
            'code' => $competency->code,
            'description' => $competency->description,
            'url' => $competency->uri?->toString(),
            'rule' => $competency->rule->toString(),
        ];
        self::assertSame($values[$column], $read[$column]);
    }

    public function testCellsAreTrimmedAndShortRowsCompleted(): void
    {
        $framework = $this->read("id,name,parent\n  a  ,  Read  \nb,Write,a,\n");

        self::assertSame('Read', $framework->get('a')->name);
        self::assertNull($framework->get('a')->parentId);
        self::assertSame('a', $framework->get('b')->parentId);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no header' => ['', 'The import is refused: The file has no header.'];
        yield 'an unknown column' => ["id,name,colour\na,A,red\n", 'The import is refused at line 1: the column "colour" is not one of id, name, parent, code, description, url and rule.'];
        yield 'a column twice' => ["id,name,nom\na,A,B\n", 'The import is refused at line 1: the column "name" is named twice.'];
        yield 'no id' => ["name,code\nA,1\n", 'The import is refused at line 1: the column "id" is required.'];
        yield 'no name' => ["id,code\na,1\n", 'The import is refused at line 1: the column "name" is required.'];
        yield 'too many cells' => ["id,name\na,A,extra\n", 'The import is refused at line 2: the row holds more cells than the header names.'];
        yield 'a bad url' => ["id,name,url\na,A,not a url\n", 'The import is refused at line 2: the url is not an absolute web address.'];
        yield 'a bad rule' => ["id,name,rule\na,A,some\n", 'The import is refused at line 2: The competency framework is refused: an aggregation rule is written "all", "at-least:N" or "manual".'];
        yield 'an empty name' => ["id,name\na,A\nb,\n", 'The import is refused at line 3: The competency framework is refused: in the competency "b", the name is empty.'];
        yield 'a missing parent' => ["id,name,parent\na,A,z\n", 'The import is refused: The competency framework is refused: the parent "z" of the competency "a" is not in the framework.'];
        yield 'text after a quote' => ["id,name\na,\"A\"x\n", 'The import is refused at line 2: a cell has text after its closing quote.'];
    }

    #[DataProvider('refused')]
    public function testAFileIsRefusedWithItsLine(string $csv, string $message): void
    {
        try {
            $this->read($csv);
            self::fail('The file is accepted.');
        } catch (InvalidImport $invalidImport) {
            self::assertSame($message, $invalidImport->getMessage());
        }
    }

    public function testTheCauseIsKept(): void
    {
        foreach (["id,name,url\na,A,x\n", "id,name,rule\na,A,x\n", "id,name,parent\na,A,z\n", ''] as $csv) {
            try {
                $this->read($csv);
                self::fail('The file is accepted.');
            } catch (InvalidImport $invalidImport) {
                self::assertNotNull($invalidImport->getPrevious());
            }
        }
    }

    public function testARefusalCarriesNoCode(): void
    {
        foreach ([InvalidImport::because('x'), InvalidImport::atLine(2, 'x'), InvalidImport::at('/a', 'x')] as $refusal) {
            self::assertSame(0, $refusal->getCode());
        }
    }

    public function testHeadersAndCellsAreTrimmedAndFoldedWithTheirAccents(): void
    {
        $framework = $this->read(" ÉNONCÉ ,ID\nRead,a\n");

        self::assertSame('Read', $framework->get('a')->name);

        $this->expectExceptionMessageIsOrContains('the column "'.str_repeat('é', 64).'" is not one of');

        $this->read('id,name,'.str_repeat('é', 100)."\na,A,1\n");
    }

    public function testTheHeadersOfAnySourceAreTrimmed(): void
    {
        $source = new class implements RowSource {
            #[Override]
            public function headers(): array
            {
                return [" id\t", ' Name '];
            }

            #[Override]
            public function rows(): iterable
            {
                yield new SourceRow(2, ['a', 'A']);
            }
        };

        self::assertSame('A', new CsvFrameworkReader()->fromRows($source, 'fw', 'T', Scale::binary())->get('a')->name);
    }

    public function testBlankExtraCellsAreIgnored(): void
    {
        self::assertSame('A', $this->read("id,name\na,A,   \n")->get('a')->name);
    }

    public function testAFrameworkRefusedWhileReadKeepsItsMessageApart(): void
    {
        try {
            $this->read("id,name,parent\na,A,z\n");
            self::fail('The file is accepted.');
        } catch (InvalidImport $invalidImport) {
            self::assertStringEndsNotWith('..', $invalidImport->getMessage());
        }

        $source = new class implements RowSource {
            #[Override]
            public function headers(): array
            {
                return ['id', 'name'];
            }

            #[Override]
            public function rows(): iterable
            {
                throw SourceRefused::because('The source broke.');
            }
        };

        try {
            new CsvFrameworkReader()->fromRows($source, 'fw', 'T', Scale::binary());
            self::fail('The source is accepted.');
        } catch (InvalidImport $invalidImport) {
            self::assertSame('The import is refused: The source broke.', $invalidImport->getMessage());
        }
    }

    public function testTheDefaultSizeIsEightMebibytes(): void
    {
        $head = "id,name\na,A";
        $eight = 8 * 1024 * 1024;
        $exact = $head.str_repeat(' ', $eight - \strlen($head));

        self::assertSame('A', $this->read($exact)->get('a')->name);

        $this->expectExceptionMessageIsOrContains('The import is refused: The file is larger than 8388608 bytes.');

        $this->read($exact.' ');
    }

    public function testTheDefaultWidthIsSixteenColumns(): void
    {
        $sixteen = 'id,name,'.implode(',', array_map(static fn (int $i): string => 'x'.$i, range(1, 14)));

        try {
            $this->read($sixteen."\na,A\n");
            self::fail('The file is accepted.');
        } catch (InvalidImport $invalidImport) {
            self::assertStringContainsString('the column "x1" is not one of', $invalidImport->getMessage());
        }

        try {
            $this->read($sixteen.",x15\na,A\n");
            self::fail('The file is accepted.');
        } catch (InvalidImport $invalidImport) {
            self::assertStringNotContainsString('is not one of', $invalidImport->getMessage());
        }
    }

    public function testAnUnknownColumnIsShownShort(): void
    {
        $this->expectExceptionMessageIsOrContains('the column "'.str_repeat('x', 64).'" is not one of');

        $this->read('id,name,'.str_repeat('x', 100)."\na,A,1\n");
    }

    public function testTheLimitsOfTheFileAreApplied(): void
    {
        $this->expectExceptionMessageIsOrContains('The import is refused: The file is larger than 10 bytes.');

        new CsvFrameworkReader(new SourceLimits(10, 10, 10))->fromString("id,name\na,A\n", 'fw', 'T', Scale::binary());
    }

    public function testTheDefaultLimitsReadTenThousandRows(): void
    {
        $csv = "id,name\n";

        for ($i = 0; $i < 10_000; ++$i) {
            $csv .= 'c'.$i.",C\n";
        }

        self::assertCount(10_000, $this->read($csv));
    }

    public function testASourceRefusedWhileReadIsAnImportRefused(): void
    {
        $source = new class implements RowSource {
            #[Override]
            public function headers(): array
            {
                return ['id', 'name'];
            }

            #[Override]
            public function rows(): iterable
            {
                yield new SourceRow(2, ['a', 'A']);

                throw SourceRefused::because('The source broke.');
            }
        };

        $this->expectExceptionMessageIsOrContains('The import is refused: The source broke.');

        new CsvFrameworkReader()->fromRows($source, 'fw', 'T', Scale::binary());
    }

    public function testAnySourceIsRead(): void
    {
        $source = new class implements RowSource {
            #[Override]
            public function headers(): array
            {
                return ['ID', 'Name'];
            }

            #[Override]
            public function rows(): iterable
            {
                yield new SourceRow(2, ['a', 'A']);
            }
        };

        self::assertSame('A', new CsvFrameworkReader()->fromRows($source, 'fw', 'T', Scale::binary(), '3')->get('a')->name);
    }

    public function testMoreRowsThanAFrameworkHoldsAreRefused(): void
    {
        $source = new class implements RowSource {
            #[Override]
            public function headers(): array
            {
                return ['id', 'name'];
            }

            #[Override]
            public function rows(): iterable
            {
                for ($i = 0; $i <= 10_000; ++$i) {
                    yield new SourceRow($i + 2, ['c'.$i, 'C']);
                }
            }
        };

        $this->expectExceptionMessageIsOrContains('The import is refused at line 10002: a framework holds at most 10000 competencies.');

        new CsvFrameworkReader()->fromRows($source, 'fw', 'T', Scale::binary());
    }
}
