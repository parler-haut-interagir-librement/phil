<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional\App;

use Override;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;

/**
 * A bundle whose package, `polls/`, declares the recipes `button` and `skip-link`.
 */
final class PollsBundle extends AbstractBundle
{
    #[Override]
    public function getPath(): string
    {
        return __DIR__.'/polls';
    }
}
