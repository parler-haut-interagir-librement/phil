<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Console;

use Generator;
use Override;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Media\Orientation;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *     bin/console phil:media:orientation [--dry-run].
 *
 * Corrects the photos kept on their side before 0.8.0 (`MediaLibrary::straighten()`), reading the file of every image,
 * collection by collection, a page at a time. The media whose focal point is to be looked at are named; a file that is
 * missing is counted. With `--dry-run`, it only counts them. To be run once: run again, it changes no width, height or
 * focal point, and renders the same photos anew.
 */
#[AsCommand(name: self::NAME, description: 'Corrects the photos kept on their side before their orientation was read')]
final class OrientationCommand extends Command
{
    public const string NAME = 'phil:media:orientation';

    /** The media read at a time, by default. */
    public const int PAGE = 100;

    /**
     * @param int<1, max> $pageSize the media read at a time
     */
    public function __construct(
        private readonly MediaRepository $media,
        private readonly MediaLibrary $library,
        private readonly int $pageSize = self::PAGE,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Counts the photos to turn, changing none');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = true === $input->getOption('dry-run');
        $turned = 0;
        $missing = 0;
        $toCheck = [];

        foreach ($this->all() as $media) {
            try {
                if (Orientation::Upright === $this->library->orientation($media)) {
                    continue;
                }

                ++$turned;

                if (!$dryRun && $this->library->straighten($media)) {
                    $toCheck[] = \sprintf('%s (%s)', $media->id, $media->file()->filename);
                }
            } catch (InvalidMedia) {
                ++$missing;
            }
        }

        if ([] !== $toCheck) {
            $io->section('Focal points to look at');
            $io->listing($toCheck);
        }

        $io->success(\sprintf($dryRun ? '%d photo(s) to turn, %d missing file(s).' : '%d photo(s) turned, %d missing file(s).', $turned, $missing));

        return Command::SUCCESS;
    }

    /**
     * @return Generator<int, Media>
     */
    private function all(): Generator
    {
        foreach ([null, ...$this->media->collections()] as $collection) {
            $offset = 0;

            do {
                $page = $this->media->inCollection($collection, $this->pageSize, $offset);
                $offset += $this->pageSize;

                yield from $page;
            } while ($this->pageSize === \count($page));
        }
    }
}
