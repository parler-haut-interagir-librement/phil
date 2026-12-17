<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\App\Membership;

use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Both attributes: `#[AsMessageHandler]` names no bus, so it would also put the command on the query bus. The kernel
 * refuses it.
 */
#[AsCommandHandler]
final readonly class ShoutingHandler
{
    #[AsMessageHandler]
    public function __invoke(RegisterMember $command): void
    {
    }
}
