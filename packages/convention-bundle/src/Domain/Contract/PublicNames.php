<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Contract;

/**
 * The name a person agreed to show in the published programme, implemented by the application: the bundle keeps only
 * references, and never publishes one.
 */
interface PublicNames
{
    /**
     * The name to show, or null to leave the person out.
     */
    public function publicName(string $person): ?string;
}
