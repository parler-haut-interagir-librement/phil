<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Infrastructure\Console;

use Phil\FieldLayoutBundle\Application\Exception\FieldLayoutBundleExceptionInterface;
use Phil\FieldLayoutBundle\Application\Layouts;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks the layouts before a deployment: each one read from its source and built by the library, so that a handle
 * placed twice or a condition that reads a later field is found before a form needs it.
 */
#[AsCommand(name: 'phil:field-layout:lint', description: 'Checks the field layouts.')]
final readonly class LintLayoutsCommand
{
    public function __construct(
        private Layouts $layouts,
    ) {
    }

    /**
     * @param list<string> $names
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The layouts to check; every layout of every source when none is given.')]
        array $names = [],
    ): int {
        try {
            $names = [] === $names ? $this->layouts->names() : $names;
        } catch (FieldLayoutBundleExceptionInterface $fieldLayoutBundleException) {
            $io->error($fieldLayoutBundleException->getMessage());

            return Command::FAILURE;
        }

        $failed = 0;

        foreach ($names as $name) {
            try {
                $this->layouts->get($name);
                $io->writeln(\sprintf('<info>OK</info> %s', $name));
            } catch (FieldLayoutBundleExceptionInterface $exception) {
                ++$failed;
                $io->writeln(\sprintf('<error>KO</error> %s', $name));
                $io->listing([$exception->getMessage()]);
            }
        }

        if ($failed > 0) {
            $io->error(\sprintf('%d of %d layouts are refused.', $failed, \count($names)));

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d layouts checked.', \count($names)));

        return Command::SUCCESS;
    }
}
