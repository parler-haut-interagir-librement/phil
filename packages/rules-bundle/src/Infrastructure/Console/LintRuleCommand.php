<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Infrastructure\Console;

use Phil\Rules\Exception\RulesException;
use Phil\RulesBundle\Application\Exception\UnknownScope;
use Phil\RulesBundle\Application\RuleScopes;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks rules in their JSON form against the condition types of a scope — before they are stored, deployed or put in
 * a fixture — and prints the fingerprint of each valid one. No file larger than the limit of the rules is read whole.
 */
#[AsCommand(name: 'phil:rules:lint', description: 'Checks rules in their JSON form against a scope and prints their fingerprint')]
final readonly class LintRuleCommand
{
    public function __construct(
        private RuleScopes $scopes,
    ) {
    }

    /**
     * @param list<string> $files
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The scope whose condition types the rules may name')]
        string $scope,
        #[Argument('The JSON files of the rules')]
        array $files,
    ): int {
        if (!$this->scopes->has($scope)) {
            $io->error(UnknownScope::named($scope, $this->scopes->names())->getMessage());

            return Command::INVALID;
        }

        $failed = 0;

        foreach ($files as $file) {
            $json = is_file($file) && is_readable($file) ? file_get_contents($file, false, null, 0, $this->scopes->limits->maxBytes + 1) : false;

            if (false === $json) {
                $io->error(\sprintf('%s: the file cannot be read.', $file));
                ++$failed;

                continue;
            }

            try {
                [, $fingerprint] = RuleScopes::canonical($this->scopes->read($scope, $json));
            } catch (RulesException $exception) {
                $io->error(\sprintf('%s: %s', $file, $exception->getMessage()));
                ++$failed;

                continue;
            }

            $io->writeln(\sprintf('%s: valid, %s', $file, $fingerprint));
        }

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }
}
