<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Infrastructure\Console;

use Phil\CustomFields\Exception\CustomFieldsExceptionInterface;
use Phil\CustomFieldsBundle\Application\Exception\CustomFieldsBundleExceptionInterface;
use Phil\CustomFieldsBundle\Application\Schema;
use Phil\CustomFieldsBundle\Application\Schemas;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks the schemas before a deployment: each one read from its source, and its field set built with each of its kits
 * chosen, so that a key brought twice or a formula that reads a missing field is found before a record needs it.
 */
#[AsCommand(name: 'phil:custom-fields:lint', description: 'Checks the custom field schemas and their kits.')]
final readonly class LintSchemasCommand
{
    public function __construct(
        private Schemas $schemas,
    ) {
    }

    /**
     * @param list<string> $names
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The schemas to check; every schema of every source when none is given.')]
        array $names = [],
    ): int {
        try {
            $names = [] === $names ? $this->schemas->names() : $names;
        } catch (CustomFieldsBundleExceptionInterface $customFieldsBundleException) {
            $io->error($customFieldsBundleException->getMessage());

            return Command::FAILURE;
        }

        $failed = 0;

        foreach ($names as $name) {
            $errors = $this->lint($name);

            if ([] === $errors) {
                $io->writeln(\sprintf('<info>OK</info> %s', $name));

                continue;
            }

            ++$failed;
            $io->writeln(\sprintf('<error>KO</error> %s', $name));
            $io->listing($errors);
        }

        if ($failed > 0) {
            $io->error(\sprintf('%d of %d schemas are refused.', $failed, \count($names)));

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d schemas checked.', \count($names)));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function lint(string $name): array
    {
        try {
            $schema = $this->schemas->get($name);
        } catch (CustomFieldsBundleExceptionInterface $customFieldsBundleException) {
            return [$customFieldsBundleException->getMessage()];
        }

        return $this->lintKits($schema);
    }

    /**
     * @return list<string>
     */
    private function lintKits(Schema $schema): array
    {
        $errors = [];

        foreach ($schema->kits->kits as $kit) {
            try {
                $schema->fieldSet([], [$kit->name]);
            } catch (CustomFieldsExceptionInterface $exception) {
                $errors[] = \sprintf('Kit "%s": %s', $kit->name, $exception->getMessage());
            }
        }

        return $errors;
    }
}
