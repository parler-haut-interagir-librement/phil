<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Fixture;

use Override;
use Phil\LivePreviewBundle\Application\Contract\PreviewAccess;

final readonly class Access implements PreviewAccess
{
    public function __construct(private bool $granted = true)
    {
    }

    #[Override]
    public function isGranted(string $target, object $subject): bool
    {
        return $this->granted;
    }
}
