<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Infrastructure\Console;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\AccessibilityStatement\Exception\AccessibilityStatementException;
use Phil\AccessibilityStatementBundle\Application\StatementReviewer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *     bin/console phil:accessibility-statement:review <version> [--at=2026-12-10].
 *
 * Records that a version kept by the `doctrine` source was found still accurate, now or on the day the review was done.
 */
#[AsCommand(name: self::NAME, description: 'Records the review of a published version of the accessibility statement')]
final class ReviewCommand extends Command
{
    public const string NAME = 'phil:accessibility-statement:review';

    public function __construct(
        private readonly StatementReviewer $reviewer,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('version', InputArgument::REQUIRED, 'The number of the version reviewed')
            ->addOption('at', null, InputOption::VALUE_REQUIRED, 'When the review was done, such as 2026-12-10 (midnight UTC) or 2026-12-10T14:00:00-05:00; now by default');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $version = $input->getArgument('version');
        $at = $input->getOption('at');
        $reviewedAt = \is_string($at) ? $this->moment($at) : null;

        if (!\is_string($version) || 1 !== preg_match('/^[1-9]\d{0,8}$/D', $version)) {
            $io->error('The version is a number from 1.');

            return Command::INVALID;
        }

        if (\is_string($at) && !$reviewedAt instanceof DateTimeImmutable) {
            $io->error('The moment of the review is a date such as 2026-12-10, or 2026-12-10T14:00:00-05:00.');

            return Command::INVALID;
        }

        try {
            $statement = $this->reviewer->review((int) $version, $reviewedAt);
        } catch (AccessibilityStatementException $accessibilityStatementException) {
            $io->error($accessibilityStatementException->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Version %d of the accessibility statement was reviewed on %s.', $statement->version, $statement->reviewedAt?->format('Y-m-d')));

        return Command::SUCCESS;
    }

    /**
     * A date at midnight UTC or a moment with its offset, as `StatementReader` reads `reviewed_at`; `null` otherwise.
     */
    private function moment(string $value): ?DateTimeImmutable
    {
        $format = match (1) {
            preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) => '!Y-m-d',
            preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $value) => 'Y-m-d\TH:i:sP',
            default => null,
        };

        if (null === $format) {
            return null;
        }

        $moment = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));

        return false === $moment || false !== DateTimeImmutable::getLastErrors() ? null : $moment;
    }
}
