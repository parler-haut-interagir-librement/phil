<?php

declare(strict_types=1);

namespace Phil\Bench\Attribute;

use Attribute;

/**
 * Measures the subject as FrankenPHP serves a page in worker mode: one process answers every request, each call of the
 * subject is one, and only the requests are timed. With tenants, the requests go to each in turn, and the subject
 * receives the tenant after the parameter set.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class WorkerMode
{
    /**
     * @param string       $reset   the method called between two requests, as the kernel resets its services
     * @param list<string> $tenants
     */
    public function __construct(public string $reset = '', public array $tenants = [])
    {
    }
}
