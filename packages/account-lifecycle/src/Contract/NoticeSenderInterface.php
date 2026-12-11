<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Contract;

use Phil\AccountLifecycle\Notice;

/**
 * Sends the warnings and reminders. A notice that fails throws: the runner then keeps the state as it was and the next
 * run sends it again.
 */
interface NoticeSenderInterface
{
    public function send(Notice $notice): void;
}
