<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Http;

/**
 * The names of the routes of `config/routes.php`.
 */
final class Routes
{
    public const string FRAME = 'phil_live_preview_frame';

    public const string RENDER = 'phil_live_preview_render';

    private function __construct()
    {
    }
}
