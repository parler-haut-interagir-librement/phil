<?php

declare(strict_types=1);

namespace Phil\Bench\Command;

use Phil\Bench\BenchmarkFiles;
use Phil\Bench\BenchmarkRunner;
use Phil\Bench\Comparison;
use Phil\Bench\Exception\InvalidBaseline;
use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Failure;
use Phil\Bench\Report\BaselineStore;
use Phil\Bench\Report\Environment;
use Phil\Bench\Report\Format;
use Phil\Bench\Report\JsonReport;
use Phil\Bench\Report\TableReport;
use Phil\Bench\Result;
use Phil\Bench\RunSettings;
use Phil\Bench\Series;
use Phil\Bench\Worker\IsolatedWorker;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'run', description: 'Measures the benchmarks, each iteration in a PHP process of its own')]
final class RunCommand
{
    /** With three iterations on each side, the Mann-Whitney test can prove nothing. */
    private const int COMPARABLE_ITERATIONS = 5;

    /**
     * @param list<string> $paths
     * @param list<string> $group
     * @param list<string> $ini
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Directories searched for *Bench.php files, or files')]
        array $paths = ['tests'],
        #[Option('The file each process requires first')]
        string $bootstrap = 'vendor/autoload.php',
        #[Option('Only the subjects whose name holds this text')]
        string $filter = '',
        #[Option('Only the subjects of this group')]
        array $group = [],
        #[Option('Replaces the revolutions of every subject, with at least one for each tenant')]
        ?int $revs = null,
        #[Option('Replaces the iterations of every subject')]
        ?int $iterations = null,
        #[Option('Replaces the warm-up of every subject')]
        ?int $warmup = null,
        #[Option('The relative deviation, in percent, above which a series is measured again')]
        float $threshold = RunSettings::DEFAULT_THRESHOLD,
        #[Option('How many more series an unstable subject may take')]
        int $retries = RunSettings::DEFAULT_RETRIES,
        #[Option('The seconds a process may take')]
        float $timeout = IsolatedWorker::DEFAULT_TIMEOUT,
        #[Option('A php.ini setting of each process, as name=value')]
        array $ini = [],
        #[Option('Keep the times as the baseline of this machine')]
        bool $baseline = false,
        #[Option('Compare the times with the baseline of this machine')]
        bool $compare = false,
        #[Option('For --compare: the change of the mode, in percent, that is not one')]
        float $tolerance = Comparison::DEFAULT_TOLERANCE,
        #[Option('The directory of the baselines')]
        string $storage = BaselineStore::DEFAULT_DIRECTORY,
        #[Option('How the results are written: table or json')]
        Format $format = Format::Table,
    ): int {
        $status = null;
        $results = [];

        try {
            if ($baseline && $compare) {
                throw new InvalidSetting('A run is either the baseline or compared with it: --baseline and --compare exclude each other.');
            }

            InvalidSetting::unlessAtLeast(0, $tolerance, 'The tolerance');

            $phpSettings = $this->settings($ini);
            $environment = Environment::current($phpSettings);
            $store = new BaselineStore($environment, $storage);
            $references = $compare ? $store->load() : [];
            $report = Format::Json === $format ? new JsonReport($io, $environment) : new TableReport($io);
            $runner = new BenchmarkRunner(new IsolatedWorker($bootstrap, $phpSettings, $timeout));
            $settings = new RunSettings($filter, $group, $revs, $iterations, $warmup, $threshold, $retries, $baseline || $compare ? self::COMPARABLE_ITERATIONS : 1);

            foreach ($runner->run(BenchmarkFiles::in($paths), $settings) as $outcome) {
                $comparison = null;

                if ($outcome instanceof Result) {
                    $results[] = $outcome;
                    $reference = $references[$outcome->variant->name()] ?? null;
                    $comparison = $reference instanceof Series ? new Comparison($reference, $outcome->series, $tolerance) : null;
                }

                $report->add($outcome, $comparison);
                $failed = $outcome instanceof Failure || true === $comparison?->isRegression();
                $status = $failed ? Command::FAILURE : $status ?? Command::SUCCESS;
            }

            $report->finish();

            if ($baseline && [] !== $results) {
                $store->save($results);
            }
        } catch (InvalidSetting|InvalidBaseline $exception) {
            $io->getErrorStyle()->error($exception->getMessage());

            return Command::INVALID;
        }

        if (null === $status && Format::Table === $format) {
            $io->writeln('No benchmark to measure.');
        }

        return $status ?? Command::SUCCESS;
    }

    /**
     * @param list<string> $settings
     *
     * @return array<string, string>
     */
    private function settings(array $settings): array
    {
        $values = [];

        foreach ($settings as $setting) {
            [$name, $value] = explode('=', $setting, 2) + ['', null];

            if (null === $value || '' === $name) {
                throw new InvalidSetting(\sprintf('A php.ini setting is written name=value, "%s" given.', $setting));
            }

            $values[$name] = $value;
        }

        return $values;
    }
}
