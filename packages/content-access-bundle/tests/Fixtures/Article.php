<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Fixtures;

use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;

/**
 * A content of an application, with its policy.
 */
final readonly class Article implements ProtectedContent
{
    public function __construct(
        public string $id,
        private AccessPolicy $policy,
    ) {
    }

    public function accessPolicy(): AccessPolicy
    {
        return $this->policy;
    }
}
