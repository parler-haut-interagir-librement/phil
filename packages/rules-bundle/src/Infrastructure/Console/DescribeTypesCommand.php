<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Infrastructure\Console;

use Phil\RulesBundle\Application\Exception\UnknownScope;
use Phil\RulesBundle\Application\RuleScopes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shows the scopes and the condition types each accepts, with their operands — as a table to read, or as JSON for a
 * rule builder or an API description.
 */
#[AsCommand(name: 'phil:rules:types', description: 'Shows the condition types of each scope and their operands')]
final readonly class DescribeTypesCommand
{
    public function __construct(
        private RuleScopes $scopes,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Only this scope')]
        ?string $scope = null,
        #[Option('Print JSON rather than a table')]
        bool $json = false,
    ): int {
        if (null !== $scope && !$this->scopes->has($scope)) {
            $io->error(UnknownScope::named($scope, $this->scopes->names())->getMessage());

            return Command::INVALID;
        }

        $described = [];

        foreach (null === $scope ? $this->scopes->names() : [$scope] as $name) {
            $described[$name] = $this->scopes->describe($name);
        }

        if ($json) {
            $io->writeln(json_encode($described, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));

            return Command::SUCCESS;
        }

        $rows = [];

        foreach ($described as $name => $types) {
            foreach ($types as $type => $operands) {
                $rows[] = [$name, $type, implode(', ', array_map(
                    static fn (array $operand): string => $operand['name'].': '.$operand['kind'].($operand['required'] ? '' : '?'),
                    $operands,
                ))];
            }
        }

        $io->table(['Scope', 'Type', 'Operands'], $rows);

        return Command::SUCCESS;
    }
}
