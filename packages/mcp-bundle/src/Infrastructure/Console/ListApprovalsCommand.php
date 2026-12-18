<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Console;

use Override;
use Phil\McpBundle\Application\Approvals;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:mcp:approvals.
 *
 * Lists the calls that write waiting for a person: the tool, the caller, the arguments as the agent gave them, and
 * when the approval expires.
 */
#[AsCommand(name: 'phil:mcp:approvals', description: 'Lists the MCP tool calls waiting for approval')]
final class ListApprovalsCommand extends Command
{
    public function __construct(
        private readonly Approvals $approvals,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $pending = $this->approvals->pending();

        if ([] === $pending) {
            $output->writeln('No MCP tool call waits for approval.');
        }

        foreach ($pending as $approval) {
            $output->writeln(\sprintf('%s  %s by %s, until %s', $approval->id, $approval->toolName, $approval->callerId, $approval->expiresAt->format(\DATE_ATOM)));
            // Escaped: the arguments come from the agent, and may carry what an outsider wrote.
            $output->writeln('    '.OutputFormatter::escape(json_encode($approval->arguments, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)));
        }

        return Command::SUCCESS;
    }
}
