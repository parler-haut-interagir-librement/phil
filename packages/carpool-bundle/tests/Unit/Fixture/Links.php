<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use Override;
use Phil\CarpoolBundle\Application\Contract\MessageLinks;

final class Links implements MessageLinks
{
    #[Override]
    public function to(string $member): string
    {
        return '/write/'.$member;
    }
}
