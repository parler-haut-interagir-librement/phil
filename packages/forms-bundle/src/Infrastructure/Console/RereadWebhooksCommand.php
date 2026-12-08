<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Console;

use Override;
use Phil\FormsBundle\Domain\Exception\InvalidForm;
use Phil\FormsBundle\Domain\Repository\FormRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:forms:reread-webhooks [--write].
 *
 * Run once after an upgrade: the webhook URLs stored before `Form::notify()` read them with `phil/url` are read again
 * by its rules. Without `--write`, nothing is saved. A URL they accept is kept in its canonical form; a URL they
 * refuse is left in place, still posted through `NoPrivateNetworkHttpClient`, and named so that the form is notified
 * again by hand: the command then fails, for a deployment script to stop on it.
 */
#[AsCommand(name: 'phil:forms:reread-webhooks', description: 'Reads the stored webhook URLs again by the rules of the forms')]
final class RereadWebhooksCommand extends Command
{
    public function __construct(
        private readonly FormRepository $forms,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('write', null, InputOption::VALUE_NONE, 'Save the URLs rewritten in their canonical form');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $write = true === $input->getOption('write');
        $read = 0;
        $rewritten = [];
        $refused = 0;

        foreach ($this->forms->forms() as $form) {
            if (null === $form->webhookUrl()) {
                continue;
            }

            ++$read;
            // A copy is not managed by Doctrine: a dry run leaves nothing that another flush could save.
            $candidate = $write ? $form : clone $form;

            try {
                if ($candidate->rereadWebhook()) {
                    $rewritten[] = $candidate;
                    $output->writeln(\sprintf('%s: %s in its canonical form.', $form->key, $write ? 'rewritten' : 'to rewrite'));
                }
            } catch (InvalidForm $invalidForm) {
                ++$refused;
                $output->writeln(\sprintf('<error>%s: refused, %s</error>', $form->key, $invalidForm->getMessage()));
            }
        }

        if ($write && [] !== $rewritten) {
            $this->forms->save(...$rewritten);
        }

        $output->writeln(\sprintf(
            '%d webhook(s) read, %d %s, %d refused.',
            $read,
            \count($rewritten),
            $write ? 'rewritten' : 'to rewrite with --write',
            $refused,
        ));

        return 0 === $refused ? Command::SUCCESS : Command::FAILURE;
    }
}
