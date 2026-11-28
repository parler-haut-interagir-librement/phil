<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Infrastructure\Console;

use Phil\ContentAccess\Exception\ContentAccessException;
use Phil\ContentAccess\Json\AccessPolicyReader;
use Phil\ContentAccess\Json\AccessPolicyWriter;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks access policies in their JSON form against the condition types of the application — the generic comparisons,
 * those of access and those the application tagged — before they are stored or deployed, and prints the fingerprint of
 * each valid one.
 */
#[AsCommand(name: 'phil:content-access:lint-policy', description: 'Checks access policies in their JSON form and prints their fingerprint')]
final readonly class LintPolicyCommand
{
    /**
     * @param int<1, max> $maxBytes the largest file read, the limit of the reader
     */
    public function __construct(
        private AccessPolicyReader $reader,
        private AccessPolicyWriter $writer,
        private int $maxBytes = 65536,
    ) {
    }

    /**
     * @param list<string> $files
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The JSON files of the policies')]
        array $files,
    ): int {
        $failed = 0;

        foreach ($files as $file) {
            $json = is_file($file) && is_readable($file) ? file_get_contents($file, false, null, 0, $this->maxBytes + 1) : false;

            if (false === $json) {
                $io->error(\sprintf('%s: the file cannot be read.', $file));
                ++$failed;

                continue;
            }

            try {
                $policy = $this->reader->fromJson($json);
            } catch (ContentAccessException $exception) {
                $io->error(\sprintf('%s: %s', $file, $exception->getMessage()));
                ++$failed;

                continue;
            }

            $io->writeln(\sprintf('%s: valid, %s', $file, $this->writer->fingerprint($policy)));
        }

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }
}
