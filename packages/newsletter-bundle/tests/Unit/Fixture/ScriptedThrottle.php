<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Fixture;

use Override;
use Phil\NewsletterBundle\Application\Contract\SendThrottle;
use Phil\NewsletterBundle\Application\Sending\SenderProfile;
use Throwable;

/**
 * A throttle that gives the waits it is told, then none, and keeps the domains it was asked for; given a failure, it
 * throws it once.
 */
final class ScriptedThrottle implements SendThrottle
{
    /** @var list<string> */
    public array $domains = [];

    public ?Throwable $failure = null;

    /**
     * @param list<int> $waits
     */
    public function __construct(
        public array $waits = [],
    ) {
    }

    #[Override]
    public function wait(SenderProfile $profile, string $domain): int
    {
        $this->domains[] = $profile->name.'|'.$domain;

        if ($this->failure instanceof Throwable) {
            [$failure, $this->failure] = [$this->failure, null];

            throw $failure;
        }

        return array_shift($this->waits) ?? 0;
    }
}
