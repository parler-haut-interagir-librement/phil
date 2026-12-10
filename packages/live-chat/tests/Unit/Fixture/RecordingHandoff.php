<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit\Fixture;

use Override;
use Phil\LiveChat\Chat;
use Phil\LiveChat\Contract\OfflineHandoffInterface;

/**
 * Keeps every chat handed off.
 */
final class RecordingHandoff implements OfflineHandoffInterface
{
    /** @var list<Chat> */
    public array $chats = [];

    #[Override]
    public function handOff(Chat $chat): void
    {
        $this->chats[] = $chat;
    }
}
