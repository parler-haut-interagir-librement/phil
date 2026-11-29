<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Infrastructure\Console;

use Phil\Rules\Exception\RulesException;
use Phil\RulesBundle\Application\Exception\UnknownScope;
use Phil\RulesBundle\Application\RuleScopes;
use Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface;
use Phil\RulesBundle\Domain\Model\NamedRule;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the stored rules, a page at a time, each checked again against its scope: a rule whose condition type was
 * unregistered, whose operands a schema now refuses or whose scope is gone is shown broken, and `--broken` fails when
 * there is one — a check to run after removing a package or lowering a limit.
 */
#[AsCommand(name: 'phil:rules:list', description: 'Lists the stored rules and checks each against its scope')]
final readonly class ListRulesCommand
{
    private const int PAGE = 200;

    public function __construct(
        private NamedRuleRepositoryInterface $rules,
        private RuleScopes $scopes,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Only the rules of this scope')]
        ?string $scope = null,
        #[Option('Only the broken rules, and fail when there is one')]
        bool $broken = false,
    ): int {
        $rows = [];
        $brokenCount = 0;
        $after = null;

        do {
            $page = $this->rules->page($scope, $after, self::PAGE);

            foreach ($page as $rule) {
                $problem = $this->problem($rule);
                $brokenCount += null === $problem ? 0 : 1;

                if (!$broken || null !== $problem) {
                    $rows[] = [$rule->name, $rule->scope, (string) $rule->revision(), substr($rule->fingerprint(), 0, 12), $problem ?? 'valid'];
                }

                $after = $rule->name;
            }
        } while (self::PAGE === \count($page));

        if ([] === $rows) {
            $io->writeln($broken ? 'No broken rule.' : 'No rule is stored.');
        } else {
            $io->table(['Name', 'Scope', 'Revision', 'Fingerprint', 'State'], $rows);
        }

        return $broken && $brokenCount > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    private function problem(NamedRule $rule): ?string
    {
        try {
            $this->scopes->read($rule->scope, $rule->definition());
        } catch (RulesException|UnknownScope $exception) {
            return 'broken: '.$exception->getMessage();
        }

        return null;
    }
}
