<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Console;

use Phil\UserBlocks\Exception\UserBlocksExceptionInterface;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocksBundle\Application\Exception\UserBlocksBundleExceptionInterface;
use Phil\UserBlocksBundle\Application\InstanceBlock;
use Phil\UserBlocksBundle\Application\InstanceBlocks;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The administrators' hand on the measures of the instance, until an administration page takes them:
 *
 *     phil:user-blocks:instance                                 # lists them
 *     phil:user-blocks:instance domain spam.example --level=ignore
 *     phil:user-blocks:instance domain spam.example --remove
 */
#[AsCommand(name: 'phil:user-blocks:instance', description: 'Lists, takes or removes the measures of the instance, which each member may lift for themselves')]
final readonly class InstanceBlocksCommand
{
    public function __construct(
        private InstanceBlocks $instance,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('"group" or "domain"')]
        ?string $kind = null,
        #[Argument('The group or the domain')]
        ?string $target = null,
        #[Option('"mute" or "ignore"')]
        string $level = 'mute',
        #[Option('Removes the measure instead')]
        bool $remove = false,
    ): int {
        if (null === $kind || null === $target) {
            $io->table(['Kind', 'Target', 'Level', 'Since'], array_map(static fn (InstanceBlock $block): array => [
                $block->target->kind->value,
                $block->target->value,
                $block->level->value,
                $block->since->format('Y-m-d H:i'),
            ], $this->instance->all()));

            return Command::SUCCESS;
        }

        try {
            $measured = Target::of(TargetKind::tryFrom($kind) ?? TargetKind::Member, $target);

            if ($remove) {
                $io->success($this->instance->remove($measured) ? 'Measure removed.' : 'The instance held no measure on it.');

                return Command::SUCCESS;
            }

            $this->instance->take($measured, RestrictionLevel::tryFrom($level) ?? RestrictionLevel::Block);
        } catch (UserBlocksBundleExceptionInterface|UserBlocksExceptionInterface $refused) {
            $io->error($refused->getMessage());

            return Command::INVALID;
        }

        $io->success('Measure taken for every member.');

        return Command::SUCCESS;
    }
}
