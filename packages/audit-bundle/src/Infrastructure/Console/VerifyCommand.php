<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Console;

use Override;
use Phil\AuditBundle\Application\TrailVerification;
use Phil\AuditBundle\Domain\Chain\ChainBreak;
use Phil\AuditBundle\Domain\Exception\UnreadableAnchors;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:audit:verify [segment…] [--tenant=reference] [--accept-explained] [--format=json].
 *
 * Verifies the trail — or, with `--tenant`, the segments of that site only — and fails loudly: every break on a line
 * of its own, and a failure code that an alert can watch. An explained break — an anchored head a covered
 * discontinuity accounts for — fails too, until someone has reviewed it: `--accept-explained` then lets the command
 * succeed when every break is explained. A break that no discontinuity explains fails whatever the options. With
 * --format=json, each segment with its state and its breaks — sequence, reason, whether explained — and never the facts
 * of a row. Anchors that cannot be read fail it too, with the reason, in `error` of the JSON: nothing was verified.
 */
#[AsCommand(name: 'phil:audit:verify', description: 'Verifies the hash chain of the audit trail against its anchors')]
final class VerifyCommand extends Command
{
    public function __construct(
        private readonly TrailVerification $verification,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addArgument('segments', InputArgument::IS_ARRAY, 'The segments to verify; every one when none is given');
        $this->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Only the segments of the site of this tenant');
        $this->addOption('accept-explained', null, InputOption::VALUE_NONE, 'Succeed when every break is explained by a covered discontinuity, once they were reviewed');
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, 'txt, or json: each segment with its state and its breaks', 'txt');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<string> $segments */
        $segments = $input->getArgument('segments');
        $tenant = $input->getOption('tenant');
        $broken = 0;
        $explained = 0;
        $json = 'json' === $input->getOption('format');

        try {
            $verified = $this->verification->verify([] === $segments ? null : $segments, \is_string($tenant) ? $tenant : null);
        } catch (UnreadableAnchors $unreadableAnchors) {
            $output->writeln($json
                ? json_encode(['segments' => [], 'broken' => 0, 'explained' => 0, 'holds' => false, 'error' => $unreadableAnchors->getMessage()], \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR)
                : $unreadableAnchors->getMessage().' No segment was verified.', OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        if ($json) {
            return $this->json($output, $verified, true === $input->getOption('accept-explained'));
        }

        if ([] === $verified) {
            $output->writeln('No segment to verify.');
        }

        foreach ($verified as $segment => $breaks) {
            $alarms = 0;

            foreach ($breaks as $break) {
                $output->writeln($break->toString());
                $alarms += $break->isAlarm() ? 1 : 0;
            }

            $broken += $alarms;
            // Read only when no segment is broken, where every break counted is an explained one.
            $explained += \count($breaks);
            $output->writeln(\sprintf('%s: %s', $segment, match (true) {
                $alarms > 0 => 'BROKEN',
                [] !== $breaks => \sprintf('holds, with %d explained break(s) to review', \count($breaks)),
                default => 'holds',
            }));
        }

        if ($broken > 0) {
            $output->writeln(\sprintf('%d break(s): the audit trail does not hold.', $broken));

            return Command::FAILURE;
        }

        if ($explained > 0 && true !== $input->getOption('accept-explained')) {
            $output->writeln(\sprintf('%d explained break(s) to review: run again with --accept-explained once they were.', $explained));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * @param array<string, list<ChainBreak>> $verified
     */
    private function json(OutputInterface $output, array $verified, bool $acceptExplained): int
    {
        $segments = [];
        $broken = 0;
        $explained = 0;

        foreach ($verified as $segment => $breaks) {
            $alarms = \count(array_filter($breaks, static fn (ChainBreak $break): bool => $break->isAlarm()));
            $broken += $alarms;
            $explained += \count($breaks) - $alarms;
            $segments[] = [
                'segment' => $segment,
                'state' => match (true) {
                    $alarms > 0 => 'broken',
                    [] !== $breaks => 'explained',
                    default => 'holds',
                },
                'breaks' => array_map(static fn (ChainBreak $break): array => ['sequence' => $break->sequence, 'reason' => $break->reason, 'explained' => $break->explained], $breaks),
            ];
        }

        $holds = 0 === $broken && (0 === $explained || $acceptExplained);
        $output->writeln(json_encode(['segments' => $segments, 'broken' => $broken, 'explained' => $explained, 'holds' => $holds], \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);

        return $holds ? Command::SUCCESS : Command::FAILURE;
    }
}
