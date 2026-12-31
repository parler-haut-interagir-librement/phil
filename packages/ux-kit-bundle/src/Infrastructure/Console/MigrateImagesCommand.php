<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\Console;

use FilesystemIterator;
use Override;
use Phil\UxKitBundle\Application\ImageMigration;
use Phil\UxKitBundle\Application\ImageMigrationFinding;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 *     bin/console phil:ux-kit:migrate-images [templates/] [--write].
 *
 * Lists, in the Twig templates of the paths given, the `img` and `picture` elements written by hand, with the `Image`
 * or `Picture` recipe proposed in place of each, or what stands in its way. Nothing changes without `--write`, which
 * rewrites only the elements proposed and leaves every other as it is, for a person to finish. A template is written
 * beside the one it replaces, then renamed over it: one that cannot be written stays whole, and the command fails.
 */
#[AsCommand(name: 'phil:ux-kit:migrate-images', description: 'Proposes the Image and Picture recipes in place of the img and picture elements of Twig templates')]
final class MigrateImagesCommand extends Command
{
    public function __construct(
        private readonly ImageMigration $migration,
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('paths', InputArgument::IS_ARRAY, 'The templates or directories of templates to read, templates/ of the project by default')
            ->addOption('write', null, InputOption::VALUE_NONE, 'Rewrite the elements proposed, and only them');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $paths = [];

        foreach ((array) $input->getArgument('paths') as $path) {
            if (\is_string($path)) {
                $paths[] = $path;
            }
        }

        $write = true === $input->getOption('write');
        $proposed = 0;
        $left = 0;
        $status = Command::SUCCESS;

        $paths = [] === $paths ? [$this->projectDir.'/templates'] : $paths;

        foreach ($paths as $path) {
            if (!file_exists($path)) {
                $output->writeln($path.': no template or directory there.');
            }
        }

        foreach ($this->templates($paths) as $file) {
            $template = (string) file_get_contents($file);
            $findings = $this->migration->find($template);
            $migrated = $this->migration->apply($template, $findings);

            if ($write && $migrated !== $template) {
                try {
                    $this->rewrite($file, $migrated);
                } catch (IOException $ioException) {
                    $output->writeln(\sprintf('%s: not rewritten, the template is as it was. %s', $file, $ioException->getMessage()), OutputInterface::OUTPUT_RAW);
                    $left += \count($findings);
                    $status = Command::FAILURE;

                    continue;
                }
            }

            foreach ($findings as $finding) {
                $this->report($output, $file, $finding, $write);
                null === $finding->proposal ? ++$left : ++$proposed;
            }
        }

        $output->writeln(\sprintf('%d element(s) %s, %d left as they are.', $proposed, $write ? 'rewritten' : 'proposed', $left));

        if (!$write && $proposed > 0) {
            $output->writeln('Read the proposals, then run again with --write to rewrite them.');
        }

        return $status;
    }

    /**
     * @throws IOException when the template is read-only or its new text cannot be written whole
     */
    private function rewrite(string $file, string $template): void
    {
        // A rename replaces a file whatever its own mode: one its owner made read-only is refused here.
        if (!is_writable($file)) {
            throw new IOException('The file is read-only.', path: $file);
        }

        // dumpFile() follows a symbolic link from an absolute path only: a path given is often relative.
        $target = realpath($file);
        new Filesystem()->dumpFile(false === $target ? $file : $target, $template);
    }

    private function report(OutputInterface $output, string $file, ImageMigrationFinding $finding, bool $write): void
    {
        $output->writeln(\sprintf('%s:%d %s', $file, $finding->line, null === $finding->proposal ? 'left as it is' : ($write ? 'rewritten' : 'proposed')));
        $output->writeln('  - '.preg_replace('/[ \t\r\n\f\v]+/', ' ', $finding->original), OutputInterface::OUTPUT_RAW);

        if (null !== $finding->proposal) {
            $output->writeln('  + '.$finding->proposal, OutputInterface::OUTPUT_RAW);
        }

        foreach ($finding->notes as $note) {
            $output->writeln('    '.$note, OutputInterface::OUTPUT_RAW);
        }
    }

    /**
     * The Twig templates of the paths, each file given and those under each directory, in the order of their names.
     *
     * @param list<string> $paths
     *
     * @return array<int, string>
     */
    private function templates(array $paths): array
    {
        $templates = [];

        foreach ($paths as $path) {
            if (is_file($path)) {
                $templates[] = $path;
            } elseif (is_dir($path)) {
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
                    if ($file instanceof SplFileInfo && str_ends_with($file->getFilename(), '.twig')) {
                        $templates[] = $file->getPathname();
                    }
                }
            }
        }

        sort($templates);

        return array_unique($templates);
    }
}
