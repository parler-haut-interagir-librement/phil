<?php

declare(strict_types=1);

namespace Phil\Bench\Report;

use Override;
use Phil\Bench\Comparison;
use Phil\Bench\Contract\Report;
use Phil\Bench\Failure;
use Phil\Bench\Result;
use Phil\Bench\Verdict;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A table for each benchmark class, written as soon as the class is measured. A column no subject of the class fills is
 * left out.
 */
final class TableReport implements Report
{
    private string $class = '';

    /** @var list<array<string, string>> */
    private array $rows = [];

    public function __construct(private readonly OutputInterface $output)
    {
    }

    #[Override]
    public function add(Result|Failure $outcome, ?Comparison $comparison = null): void
    {
        if ($outcome instanceof Failure) {
            $this->finish();
            $this->output->writeln(\sprintf('<error>%s</error>  %s', OutputFormatter::escape($outcome->subject), OutputFormatter::escape($outcome->message)));

            return;
        }

        if ($outcome->variant->class !== $this->class) {
            $this->finish();
            $this->class = $outcome->variant->class;
        }

        $this->rows[] = [...$this->measured($outcome), ...$this->compared($comparison)];
    }

    #[Override]
    public function finish(): void
    {
        if ([] === $this->rows) {
            return;
        }

        $columns = array_filter(array_keys($this->rows[0]), fn (string $column): bool => [''] !== array_unique(array_column($this->rows, $column)));

        new Table($this->output)
            ->setHeaderTitle(OutputFormatter::escape($this->class))
            ->setHeaders($columns)
            ->setRows(array_map(static fn (array $row): array => array_map(static fn (string $column): string => $row[$column], $columns), $this->rows))
            ->render();
        $this->rows = [];
    }

    /**
     * @return array<string, string>
     */
    private function measured(Result $result): array
    {
        $variant = $result->variant;
        $series = $result->series;
        $deviation = \sprintf('±%.1f %%', $series->relativeDeviation());

        return [
            'Subject' => OutputFormatter::escape($variant->method),
            'Set' => OutputFormatter::escape($variant->set),
            'Revs' => (string) $variant->revolutions,
            'Its' => (string) $variant->iterations,
            'Memory' => Quantity::bytes($series->peakMemory()),
            'Mode' => Quantity::duration($series->mode()),
            'Deviation' => $result->stable ? $deviation : \sprintf('<comment>%s, unstable after %d series</comment>', $deviation, $result->attempts),
            'Queries' => $this->queries($series->queries()),
            'Retained' => null === $series->retainedMemory() ? '' : Quantity::bytes($series->retainedMemory()),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function compared(?Comparison $comparison): array
    {
        if (!$comparison instanceof Comparison) {
            return ['Baseline' => '', 'Change' => '', 'p' => '', 'Verdict' => ''];
        }

        $verdict = $comparison->verdict->value;

        if ($comparison->sendsMoreQueries()) {
            $verdict .= \sprintf(', more queries than %s', $this->queries($comparison->baseline->queries()));
        }

        return [
            'Baseline' => Quantity::duration($comparison->baseline->mode()),
            'Change' => \sprintf('%+.1f %%', $comparison->change),
            'p' => \sprintf('%.3f', $comparison->pValue),
            'Verdict' => match (true) {
                $comparison->isRegression() => \sprintf('<error>%s</error>', $verdict),
                Verdict::Faster === $comparison->verdict => \sprintf('<info>%s</info>', $verdict),
                default => $verdict,
            },
        ];
    }

    private function queries(?float $queries): string
    {
        return null === $queries ? '' : (string) round($queries, 2);
    }
}
