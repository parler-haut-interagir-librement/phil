<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

/**
 * What a wait estimate rests on.
 */
enum EstimateBasis: string
{
    /** The pace measured on the parties served during the throughput window. */
    case Measured = 'measured';

    /** The service time of the policy, when too few parties were served during the window. */
    case Configured = 'configured';
}
