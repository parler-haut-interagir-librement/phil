<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Console;

use Phil\PodcastBundle\Application\Import\PodcastImport;
use Phil\PodcastBundle\Application\Import\RemoteFeed;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Imports a podcast, its episodes and their files. Run again, it goes on where it stopped and takes what is new there.
 */
#[AsCommand(name: self::NAME, description: 'Imports a podcast from its feed on another host, each episode with its guid')]
final readonly class ImportCommand
{
    public const string NAME = 'phil:podcast:import';

    public function __construct(
        private PodcastImport $import,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The address of the feed on the other host')]
        string $feed,
        #[Argument('What names the podcast in its addresses here')]
        string $slug,
        #[Option('Read the feed and change nothing')]
        bool $dryRun = false,
        #[Option('Leave the audio, the transcripts and the chapters on the other host')]
        bool $linkOnly = false,
    ): int {
        try {
            $read = $this->import->read($feed);
            $io->text(\sprintf('%d episodes read, %d that cannot be imported.', \count($read->items), \count($read->skipped)));

            if ($dryRun) {
                $this->warn($io, $read);
                $this->warnOfDurations($io, $read);
                $io->text(match (true) {
                    $read->locked => 'The feed is locked: unlock it on its host first.',
                    !$read->details instanceof ShowDetails => 'The feed lacks a title, a description, a language, a cover or a category.',
                    default => 'The feed can be imported.',
                });

                return Command::SUCCESS;
            }

            $podcast = $this->import->create($slug, $read);
        } catch (InputRefused $inputRefused) {
            $io->error($inputRefused->getMessage());

            return Command::FAILURE;
        }

        return $this->episodes($io, $podcast, $read, $linkOnly);
    }

    private function episodes(SymfonyStyle $io, Podcast $podcast, RemoteFeed $feed, bool $linkOnly): int
    {
        $this->warn($io, $feed);
        $added = 0;
        $failed = \count($feed->skipped);

        foreach ($feed->items as $item) {
            try {
                $imported = $this->import->add($podcast->id, $item);
                $added += $imported->added ? 1 : 0;
                $missing = $linkOnly ? [] : $this->import->copy($imported->episode->id, $item);
            } catch (InputRefused $refused) {
                $missing = [$refused->refusal];
            }

            foreach ($missing as $refusal) {
                $this->line($io, $item->details->title, $refusal);
            }

            $failed += [] === $missing ? 0 : 1;
        }

        $io->text(\sprintf('%d episodes added, %d already here or incomplete.', $added, \count($feed->items) - $added));

        if ($failed > 0) {
            $io->warning(\sprintf('%d episodes are missing or incomplete: correct them, then run the command again.', $failed));

            return Command::FAILURE;
        }

        $io->success('The podcast is imported. Ask its old host for a permanent redirection to the feed here.');

        return Command::SUCCESS;
    }

    private function warn(SymfonyStyle $io, RemoteFeed $feed): void
    {
        foreach ($feed->skipped as $skipped) {
            $this->line($io, $skipped->title, $skipped->refusal);
        }
    }

    /**
     * Without this, a dry run would say nothing of the episodes the import refuses for want of a duration.
     */
    private function warnOfDurations(SymfonyStyle $io, RemoteFeed $feed): void
    {
        foreach ($feed->items as $item) {
            if (null === $item->duration) {
                $this->line($io, $item->details->title, Refusal::AudioDuration);
            }
        }
    }

    private function line(SymfonyStyle $io, string $title, Refusal $refusal): void
    {
        $io->text(\sprintf('- %s: %s', OutputFormatter::escape('' === $title ? '(untitled)' : $title), $refusal->value));
    }
}
