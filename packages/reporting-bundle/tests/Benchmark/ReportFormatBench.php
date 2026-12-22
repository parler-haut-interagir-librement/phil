<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Tests\Benchmark;

use Generator;
use Phil\Bench\Attribute\AfterMethods;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\ReportingBundle\Application\Contract\ReportFormat;
use Phil\ReportingBundle\Application\Report\ReportStream;
use Phil\ReportingBundle\Infrastructure\Format\CsvFormat;
use Phil\ReportingBundle\Infrastructure\Format\JsonFormat;

/**
 * An export writes every row of a report as it comes, to a file, the standard output or the body of a response: the
 * time must stay linear in the rows and the memory flat, whatever the number of rows. The stream is a file, as an
 * export on disk or to the output is, so that each write the format makes costs what it costs there.
 */
#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Groups('reporting')]
final class ReportFormatBench
{
    private const array COLUMNS = ['Day', 'Course', 'Enrolled', 'Completed', 'Rate', 'Teacher', 'Active', 'Note'];

    private int $rows = 0;

    private ReportFormat $format;

    private ReportStream $stream;

    public function __construct()
    {
        $this->format = new JsonFormat();
        $this->stream = ReportStream::temporary();
    }

    /**
     * @param array{rows: int, format: string} $params
     */
    public function setUp(array $params): void
    {
        $this->rows = $params['rows'];
        $this->format = 'csv' === $params['format'] ? new CsvFormat() : new JsonFormat();
        // A temporary file from the first byte: what a file, the output or a response body costs per write.
        $this->stream = ReportStream::of(fopen('php://temp/maxmemory:0', 'w+'));
    }

    public function tearDown(): void
    {
        $this->stream->close();
    }

    #[ParamProviders('sizes')]
    #[Revs(1)]
    #[Iterations(5)]
    public function benchWrite(): void
    {
        $this->format->write($this->stream, self::COLUMNS, $this->generate());
    }

    /**
     * @return Generator<string, array{rows: int, format: string}>
     */
    public function sizes(): Generator
    {
        foreach (['json', 'csv'] as $format) {
            foreach ([1_000, 10_000, 100_000] as $rows) {
                yield \sprintf('%s, %d rows', $format, $rows) => ['rows' => $rows, 'format' => $format];
            }
        }
    }

    /**
     * Rows as a query gives them, one at a time: never all of them in memory.
     *
     * @return Generator<int, list<bool|float|int|string|null>>
     */
    private function generate(): Generator
    {
        for ($i = 0; $i < $this->rows; ++$i) {
            yield [\sprintf('2026-11-%02d', $i % 28 + 1), 'Course n°'.$i, $i, intdiv($i, 2), $i / 3, 0 === $i % 5 ? null : 'Élise '.$i, 0 === $i % 2, 'notes/'.$i];
        }
    }
}
