<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Functional\App;

/**
 * An event of the application: a member joined.
 */
final readonly class MemberJoined
{
    public function __construct(
        public string $memberId,
    ) {
    }
}
