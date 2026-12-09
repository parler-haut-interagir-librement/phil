<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Contract;

use Closure;

/**
 * Work kept until the response is sent, so that how long a page takes to answer tells nothing of what the work found:
 * a reset asked for a known address and one asked for an unknown address answer in the same time. The bundle's adapter
 * runs the work at `kernel.terminate`, after PHP-FPM has handed the response over, in the same process: nothing of it
 * waits in a queue.
 */
interface AfterResponse
{
    /**
     * @param Closure(): void $work
     */
    public function defer(Closure $work): void;
}
