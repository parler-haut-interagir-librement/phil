<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Infrastructure\Console;

use Phil\GlossaryBundle\Application\Audit\Conflict;
use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Domain\Exception\GlossaryExceptionInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the spellings the terms of a glossary get in each other's way over; fails when there is one, for a check before
 * a deployment.
 */
#[AsCommand(name: self::NAME, description: 'Lists the spellings two terms of a glossary share, or that one corrects and another links from.')]
final readonly class AuditCommand
{
    public const string NAME = 'phil:glossary:audit';

    public function __construct(
        private Glossary $glossary,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The locale of the glossary, as "fr" or "fr_CA".')]
        string $locale,
        #[Option(description: 'The glossary key; the default glossary when left out.')]
        ?string $glossary = null,
    ): int {
        try {
            $scope = $this->glossary->scope($locale, $glossary);
        } catch (GlossaryExceptionInterface $glossaryException) {
            $io->error($glossaryException->getMessage());

            return Command::INVALID;
        }

        $conflicts = $this->glossary->conflicts($scope);

        if ([] === $conflicts) {
            $io->success(\sprintf('The %d terms of "%s" get in no one\'s way.', \count($this->glossary->entries($scope)), $scope->key()));

            return Command::SUCCESS;
        }

        $io->table(['Spelling', 'Conflict', 'Terms'], array_map(static fn (Conflict $conflict): array => [$conflict->spelling, $conflict->kind->value, implode(', ', $conflict->slugs)], $conflicts));
        $io->error(\sprintf('%d spellings of "%s" are in conflict.', \count($conflicts), $scope->key()));

        return Command::FAILURE;
    }
}
