<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\Console;

use Override;
use Phil\SecretsRotation\Advance;
use Phil\SecretsRotation\Step;
use Phil\SecretsRotationBundle\Application\SecretsAdvancer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:secrets-rotation:advance                 # every secret of the inventory
 *     bin/console phil:secrets-rotation:advance remember-me     # one secret.
 *
 * What the daily schedule does, on demand and at deployment: it initializes the rings the store does not hold yet.
 * It fails when a secret could not advance or a tester refused its staged key, for a deployment or a cron to notice.
 */
#[AsCommand(name: 'phil:secrets-rotation:advance', description: 'Takes every rotation step that is due')]
final class AdvanceCommand extends Command
{
    public function __construct(
        private readonly SecretsAdvancer $advancer,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addArgument('secrets', InputArgument::IS_ARRAY, 'The secrets to advance; none advances the whole inventory');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<string> $secrets */
        $secrets = $input->getArgument('secrets');
        $status = Command::SUCCESS;

        foreach ($this->advancer->advance($secrets) as $secret => $outcome) {
            if (!$outcome instanceof Advance) {
                $output->writeln(\sprintf('<error>%s: %s</error>', $secret, $outcome->getMessage()));
                $status = Command::FAILURE;

                continue;
            }

            if ($outcome->took(Step::Refused)) {
                $status = Command::FAILURE;
            }

            $output->writeln($this->describe($outcome));
        }

        return $status;
    }

    private function describe(Advance $advance): string
    {
        $steps = [] === $advance->steps
            ? 'nothing due'
            : implode(', ', array_map(static fn (Step $step): string => $step->value, $advance->steps));
        $reason = null === $advance->reason ? '' : ' ('.$advance->reason.')';

        return \sprintf('%s: %s%s; version %d signs', $advance->secret, $steps, $reason, $advance->ring->current()->version);
    }
}
