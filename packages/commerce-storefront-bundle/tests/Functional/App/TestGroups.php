<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional\App;

use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups;

/**
 * The groups a test gives each customer, the guests' under the empty key, and how often they were asked.
 */
final class TestGroups implements CustomerGroups
{
    /** @var array<string, list<string>> */
    public static array $groups = [];

    public static int $asked = 0;

    #[Override]
    public function groupsOf(?string $customer): array
    {
        ++self::$asked;

        return self::$groups[$customer ?? ''] ?? [];
    }
}
