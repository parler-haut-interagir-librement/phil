<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use Override;
use Phil\LiveChat\Contract\OfflineHandoffInterface;

/**
 * The default hand-off: an offline chat only waits in the queue, for the first agent who comes.
 */
final readonly class KeepInQueue implements OfflineHandoffInterface
{
    #[Override]
    public function handOff(Chat $chat): void
    {
    }
}
