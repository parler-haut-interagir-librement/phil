<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Console;

use Override;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Application\Exception\UnknownApproval;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:mcp:approve 3f9c2a7d0e1b4c5a6d7e
 *     bin/console phil:mcp:approve 3f9c2a7d0e1b4c5a6d7e --deny.
 *
 * Approves a waiting call that writes, which then runs once when the agent calls again with the same arguments, or
 * denies it for good.
 */
#[AsCommand(name: 'phil:mcp:approve', description: 'Approves or denies an MCP tool call waiting for approval')]
final class DecideApprovalCommand extends Command
{
    public function __construct(
        private readonly Approvals $approvals,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::REQUIRED, 'The approval, as phil:mcp:approvals lists it')
            ->addOption('deny', null, InputOption::VALUE_NONE, 'Denies the call instead');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = $input->getArgument('id');
        $id = \is_string($id) ? $id : '';

        $deny = true === $input->getOption('deny');

        try {
            $approval = $deny ? $this->approvals->deny($id) : $this->approvals->approve($id);
        } catch (UnknownApproval $unknownApproval) {
            $output->writeln($unknownApproval->getMessage());

            return Command::FAILURE;
        }

        $output->writeln(\sprintf('%s %s: %s by %s.', $deny ? 'Denied' : 'Approved', $approval->id, $approval->toolName, $approval->callerId));

        return Command::SUCCESS;
    }
}
