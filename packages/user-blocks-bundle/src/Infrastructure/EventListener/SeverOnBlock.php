<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\EventListener;

use Phil\UserBlocks\Event\RestrictionAdded;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocksBundle\Application\Contract\SeversOnBlockInterface;

/**
 * Once a member blocks another, asks each feature to undo what ties them: a block refuses every new interaction, and
 * this drops those made before it, such as a follow (Mastodon and Lemmy do the same).
 */
final readonly class SeverOnBlock
{
    public const string TAG = 'phil_user_blocks.severs_on_block';

    /**
     * @param iterable<SeversOnBlockInterface> $severers
     */
    public function __construct(
        private iterable $severers,
    ) {
    }

    public function __invoke(RestrictionAdded $added): void
    {
        if (RestrictionLevel::Block !== $added->level || TargetKind::Member !== $added->kind) {
            return;
        }

        foreach ($this->severers as $severer) {
            $severer->sever($added->owner, $added->target);
        }
    }
}
