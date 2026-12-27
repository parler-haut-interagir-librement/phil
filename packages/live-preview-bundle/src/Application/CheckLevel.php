<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

/**
 * How much the result of a check matters.
 */
enum CheckLevel: string
{
    case Error = 'error';
    case Warning = 'warning';
    case Notice = 'notice';
}
