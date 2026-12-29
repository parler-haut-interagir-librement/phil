<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Display\App\GreetingBundle;

use Override;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;

/**
 * A third-party bundle with a catalog, which the `Shared` context of the application translates again.
 */
final class GreetingBundle extends AbstractBundle
{
    #[Override]
    public function getPath(): string
    {
        return __DIR__;
    }
}
