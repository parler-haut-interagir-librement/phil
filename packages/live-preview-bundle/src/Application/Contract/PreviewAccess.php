<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application\Contract;

/**
 * Who may preview a content. By default, whoever may edit it, as the voters of the application say.
 */
interface PreviewAccess
{
    /**
     * @param string $target the name of the target
     */
    public function isGranted(string $target, object $subject): bool;
}
