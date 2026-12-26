<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Console;

use Phil\PodcastBundle\Application\FeedCheck;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tells what to correct in the public feed of a podcast before a directory reads it.
 */
#[AsCommand(name: self::NAME, description: 'Checks the public feed of a podcast before it goes to the directories')]
final readonly class CheckCommand
{
    public const string NAME = 'phil:podcast:check';

    public function __construct(
        private PodcastRepository $podcasts,
        private FeedCheck $check,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('What names the podcast in its addresses')]
        string $slug,
    ): int {
        $podcast = $this->podcasts->bySlug($slug);

        if (!$podcast instanceof Podcast) {
            $io->error('No such podcast.');

            return Command::FAILURE;
        }

        $findings = $this->check->findings($podcast);

        foreach ($findings as $finding) {
            $io->text(\sprintf('- %s: %s', OutputFormatter::escape($finding->episode ?? 'the podcast'), $finding->issue->value));
        }

        if ([] !== $findings) {
            $io->error('Correct the feed before you give it to a directory.');

            return Command::FAILURE;
        }

        $io->success('The feed follows PSP-1. The size of the covers is not checked: 1400 to 3000 pixels, square.');

        return Command::SUCCESS;
    }
}
