<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional\App;

use Phil\RateLimitBundle\Application\Event\AbuseDetected;

/**
 * The kinds reported to the channel of abuse during a test.
 */
final class RecordedAbuse
{
    /** @var list<string> */
    public array $kinds = [];

    public function __invoke(AbuseDetected $abuse): void
    {
        $this->kinds[] = $abuse->kind;
    }
}
