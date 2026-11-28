<?php

declare(strict_types=1);

namespace Phil\Competencies\Import;

use Phil\Competencies\AggregationRule;
use Phil\Competencies\Competency;
use Phil\Competencies\Exception\InvalidFramework;
use Phil\Competencies\Exception\InvalidImport;
use Phil\Competencies\Framework;
use Phil\Competencies\Scale;
use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Source\SourceLimits;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * Reads a framework from a CSV file: one competency a row, under a header that names its columns — `id` and `name`
 * required; `parent`, `code`, `description`, `url` and `rule` optional —, in English or in French, in any case. A row
 * may come before its parent; siblings keep the order of the file. The file is read by phil/import-wizard, within its
 * bounds — 8 MiB, 10 000 rows and 16 columns by default —, its encoding checked and its delimiter detected; a blank row
 * is skipped. The reading is strict: an unknown or repeated column, a malformed row, a refused value or a tree that
 * is not one refuses the whole file, with the line at fault.
 *
 * The reader keeps nothing between two calls.
 */
final readonly class CsvFrameworkReader
{
    /** @var array<string, string> each accepted header, folded, by the column it names */
    private const array HEADERS = [
        'id' => 'id', 'identifier' => 'id', 'identifiant' => 'id',
        'name' => 'name', 'nom' => 'name', 'statement' => 'name', 'énoncé' => 'name', 'title' => 'name', 'titre' => 'name',
        'parent' => 'parent', 'parent id' => 'parent', 'parent identifier' => 'parent', 'parent identifiant' => 'parent',
        'code' => 'code', 'human coding scheme' => 'code',
        'description' => 'description', 'full statement' => 'description',
        'url' => 'url', 'uri' => 'url', 'adresse' => 'url',
        'rule' => 'rule', 'aggregation' => 'rule', 'règle' => 'rule', 'cumul' => 'rule',
    ];

    public function __construct(
        private SourceLimits $limits = new SourceLimits(8 * 1024 * 1024, Framework::MAX_COMPETENCIES, 16),
    ) {
    }

    /**
     * @throws InvalidImport when the file, a row or the framework is refused
     */
    public function fromString(string $csv, string $frameworkId, string $title, Scale $scale, string $version = ''): Framework
    {
        try {
            $source = CsvRowSource::fromString($csv, null, $this->limits);
        } catch (SourceRefused $sourceRefused) {
            throw InvalidImport::because(rtrim($sourceRefused->getMessage(), '.'), $sourceRefused);
        }

        return $this->fromRows($source, $frameworkId, $title, $scale, $version);
    }

    /**
     * Reads the rows of any source: the CSV source of phil/import-wizard, or an adapter of another format.
     *
     * @throws InvalidImport when the source, a row or the framework is refused
     */
    public function fromRows(RowSource $source, string $frameworkId, string $title, Scale $scale, string $version = ''): Framework
    {
        $competencies = [];

        try {
            $columns = $this->columns($source->headers());

            foreach ($source->rows() as $row) {
                if ($row->isBlank()) {
                    continue;
                }

                if ($row->malformed) {
                    throw InvalidImport::atLine($row->line, 'a cell has text after its closing quote');
                }

                if (\count($competencies) >= Framework::MAX_COMPETENCIES) {
                    throw InvalidImport::atLine($row->line, \sprintf('a framework holds at most %d competencies', Framework::MAX_COMPETENCIES));
                }

                $competencies[] = $this->competency($row->line, $this->cells($row->line, $columns, $row->cells));
            }
        } catch (SourceRefused $sourceRefused) {
            throw InvalidImport::because(rtrim($sourceRefused->getMessage(), '.'), $sourceRefused);
        }

        try {
            return new Framework($frameworkId, $title, $scale, $competencies, version: $version);
        } catch (InvalidFramework $invalidFramework) {
            throw InvalidImport::because(rtrim($invalidFramework->getMessage(), '.'), $invalidFramework);
        }
    }

    /**
     * @param list<string> $headers
     *
     * @return array<int, string> the column each position names
     */
    private function columns(array $headers): array
    {
        $columns = [];

        foreach ($headers as $position => $header) {
            $folded = (string) preg_replace('/[\s_-]+/u', ' ', mb_strtolower(trim($header), 'UTF-8'));
            $column = self::HEADERS[$folded] ?? throw InvalidImport::atLine(1, \sprintf('the column "%s" is not one of id, name, parent, code, description, url and rule', mb_substr($header, 0, 64)));

            if (\in_array($column, $columns, true)) {
                throw InvalidImport::atLine(1, \sprintf('the column "%s" is named twice', $column));
            }

            $columns[$position] = $column;
        }

        foreach (['id', 'name'] as $required) {
            if (!\in_array($required, $columns, true)) {
                throw InvalidImport::atLine(1, \sprintf('the column "%s" is required', $required));
            }
        }

        return $columns;
    }

    /**
     * @param array<int, string> $columns
     * @param list<string>       $cells
     *
     * @return array<string, string> the trimmed cell of each column, empty when the row is shorter
     */
    private function cells(int $line, array $columns, array $cells): array
    {
        foreach (\array_slice($cells, \count($columns)) as $extra) {
            if ('' !== trim($extra)) {
                throw InvalidImport::atLine($line, 'the row holds more cells than the header names');
            }
        }

        $values = [];

        foreach ($columns as $position => $column) {
            $values[$column] = trim($cells[$position] ?? '');
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     */
    private function competency(int $line, array $values): Competency
    {
        $parent = $values['parent'] ?? '';
        $url = $values['url'] ?? '';
        $rule = $values['rule'] ?? '';

        try {
            return new Competency(
                $values['id'],
                $values['name'],
                '' === $parent ? null : $parent,
                $values['code'] ?? '',
                $values['description'] ?? '',
                '' === $url ? null : Url::fromString($url),
                '' === $rule ? null : AggregationRule::fromString($rule),
            );
        } catch (InvalidFramework $invalidFramework) {
            throw InvalidImport::atLine($line, rtrim($invalidFramework->getMessage(), '.'), $invalidFramework);
        } catch (InvalidUrl $invalidUrl) {
            throw InvalidImport::atLine($line, 'the url is not an absolute web address', $invalidUrl);
        }
    }
}
