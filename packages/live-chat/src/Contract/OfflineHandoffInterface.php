<?php

declare(strict_types=1);

namespace Phil\LiveChat\Contract;

use Phil\LiveChat\Chat;

/**
 * What becomes of a chat opened while nobody answers: the help desk of the application takes its conversation as a
 * request, a message tells the staff. It is called once, after the chat is kept, with the chat in the offline status;
 * the chat stays in the queue whatever it does, until an agent takes or closes it.
 */
interface OfflineHandoffInterface
{
    public function handOff(Chat $chat): void;
}
